<?php

declare(strict_types=1);

namespace App\Modules\Sos\Actions;

use App\Modules\Identity\Models\User;
use App\Modules\Sos\Enums\SosStatus;
use App\Modules\Sos\Exceptions\SosAlreadyAcknowledgedException;
use App\Modules\Sos\Exceptions\SosClosedException;
use App\Modules\Sos\Models\SosLocation;
use App\Modules\Sos\Models\SosNote;
use App\Modules\Sos\Models\SosRequest;
use App\Shared\Geo\GeoPoint;
use App\Shared\Outbox\Outbox;
use Illuminate\Support\Facades\DB;

/**
 * Status changes and the location trail (docs/api/sos.md §1, §3, §4). Every status change goes
 * through the outbox (SosStatusChanged, ADR-008) in the same transaction.
 */
final readonly class ManageSos
{
    public function __construct(private Outbox $outbox) {}

    /** Decision S4: extra points within 10 seconds are ignored; at most 120 are kept. */
    public function addLocation(SosRequest $sos, GeoPoint $point, ?int $accuracy): void
    {
        DB::transaction(function () use ($sos, $point, $accuracy): void {
            $locked = $this->lockActive($sos->id);
            $last = SosLocation::query()->where('sos_id', $locked->id)->max('recorded_at');

            if (is_string($last) && now()->diffInSeconds($last, true) < SosLocation::MIN_SECONDS_APART) {
                return;
            }

            SosLocation::query()->create(['sos_id' => $locked->id, 'location' => $point->toPoint(), 'accuracy_m' => $accuracy, 'recorded_at' => now()]);

            $keep = SosLocation::query()->where('sos_id', $locked->id)->orderByDesc('recorded_at')->orderByDesc('id')
                ->limit(SosLocation::MAX_POINTS)->pluck('id');
            SosLocation::query()->where('sos_id', $locked->id)->whereNotIn('id', $keep)->delete();
        });
    }

    public function cancel(SosRequest $sos): SosRequest
    {
        return $this->close($sos, null, SosStatus::Cancelled);
    }

    public function acknowledge(User $operator, SosRequest $sos): SosRequest
    {
        return DB::transaction(function () use ($operator, $sos): SosRequest {
            $locked = $this->lockActive($sos->id);

            if ($locked->status === SosStatus::Acknowledged) {
                throw new SosAlreadyAcknowledgedException;
            }

            $locked->forceFill(['status' => SosStatus::Acknowledged, 'acknowledged_by' => $operator->id, 'acknowledged_at' => now()])->save();
            $this->outbox->record('sos.status_changed', 'sos_request', $locked->id, ['sos_request_id' => $locked->id, 'status' => SosStatus::Acknowledged->value]);
            $this->audit($operator, $locked, 'sos.acknowledged');

            return $locked;
        });
    }

    /** Operators close with an outcome (S5); the user cancels (operator null). */
    public function close(SosRequest $sos, ?User $operator, SosStatus $outcome, ?string $note = null): SosRequest
    {
        return DB::transaction(function () use ($sos, $operator, $outcome, $note): SosRequest {
            $locked = $this->lockActive($sos->id);

            $locked->forceFill(['status' => $outcome, 'closed_by' => $operator?->id, 'closed_at' => now()])->save();

            if ($operator !== null && $note !== null && $note !== '') {
                SosNote::query()->create(['sos_id' => $locked->id, 'author_id' => $operator->id, 'body' => $note]);
            }

            $this->outbox->record('sos.status_changed', 'sos_request', $locked->id, ['sos_request_id' => $locked->id, 'status' => $outcome->value]);

            if ($operator !== null) {
                $this->audit($operator, $locked, 'sos.closed', ['outcome' => $outcome->value]);
            }

            return $locked;
        });
    }

    public function addNote(User $operator, SosRequest $sos, string $body): SosNote
    {
        $note = SosNote::query()->create(['sos_id' => $sos->id, 'author_id' => $operator->id, 'body' => $body]);
        $this->audit($operator, $sos, 'sos.note_added');

        return $note;
    }

    private function lockActive(string $id): SosRequest
    {
        $sos = SosRequest::query()->lockForUpdate()->findOrFail($id);

        if (! $sos->status->isActive()) {
            throw new SosClosedException;
        }

        return $sos;
    }

    /** @param  array<string, mixed>  $properties */
    private function audit(User $operator, SosRequest $sos, string $event, array $properties = []): void
    {
        activity('sos')->causedBy($operator)->performedOn($sos)->event($event)->withProperties($properties)->log($event);
    }
}
