<?php

declare(strict_types=1);

namespace App\Modules\Sos\Actions;

use App\Modules\Identity\Enums\ConsentPurpose;
use App\Modules\Identity\Models\User;
use App\Modules\Sos\Enums\SosKind;
use App\Modules\Sos\Enums\SosStatus;
use App\Modules\Sos\Models\SosLocation;
use App\Modules\Sos\Models\SosRequest;
use App\Shared\Contracts\CityLocator;
use App\Shared\Contracts\MedicalSummaryProvider;
use App\Shared\Geo\GeoPoint;
use App\Shared\Outbox\Outbox;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * POST /me/sos. Runs inside the idempotency transaction (ADR-005): the SOS, its key and its outbox
 * message commit together. The user's row is locked so two requests at once create one SOS.
 */
final readonly class RaiseSos
{
    /** The Phase 1 service city. */
    public const SERVICE_CITY = 'madinah';

    public function __construct(
        private Outbox $outbox,
        private CityLocator $locator,
        private MedicalSummaryProvider $medical,
    ) {}

    /** @return array{0: SosRequest, 1: bool} the SOS and whether it was created now */
    public function execute(User $user, GeoPoint $point, ?int $accuracy, SosKind $kind, ?string $note): array
    {
        return DB::transaction(function () use ($user, $point, $accuracy, $kind, $note): array {
            User::query()->whereKey($user->id)->lockForUpdate()->first();

            $recent = SosRequest::query()
                ->where('user_id', $user->id)
                ->whereIn('status', SosStatus::activeValues())
                ->where('created_at', '>=', now()->subMinutes(SosRequest::REUSE_MINUTES))
                ->latest('id')
                ->first();

            if ($recent !== null) {
                return [$recent, false];
            }

            [$cityId, $zoneId, $outside] = $this->area($point);

            $sos = new SosRequest([
                'user_id' => $user->id,
                'status' => SosStatus::Open,
                'kind' => $kind,
                'note' => $note,
                'location' => $point->toPoint(),
                'accuracy_m' => $accuracy,
                'city_id' => $cityId,
                'zone_id' => $zoneId,
                'outside_service_area' => $outside,
                'name' => $user->name,
                'phone' => $user->phone,
                'locale' => $user->preferredLocale(),
            ]);
            $sos->save();

            // ADR-007: the medical summary only with sos_share consent; never the live profile later.
            if ($user->hasConsent(ConsentPurpose::SosShare)) {
                $sos->medical_snapshot = $this->medical->summaryFor($user->id, 'sos_snapshot:'.$sos->id);
                $sos->save();
            }

            SosLocation::query()->create(['sos_id' => $sos->id, 'location' => $point->toPoint(), 'accuracy_m' => $accuracy, 'recorded_at' => now()]);

            $this->outbox->record('sos.requested', 'sos_request', $sos->id, ['sos_request_id' => $sos->id]);

            return [$sos, true];
        });
    }

    /**
     * Decision S2: never refuse an SOS for its place; flag it instead. Phase 1 serves Madinah; while
     * its boundary is not loaded (GIS files pending) nothing can be flagged. A locator failure must
     * not block an emergency either.
     *
     * @return array{0: string|null, 1: string|null, 2: bool}
     */
    private function area(GeoPoint $point): array
    {
        try {
            $found = $this->locator->locate($point);
            $cityId = $found['city_id'] ?? $this->locator->activeCityId(self::SERVICE_CITY);
            $inside = $cityId !== null && $this->locator->cityContains($cityId, $point);

            return [$inside ? $cityId : null, $found['zone_ids'][0] ?? null, ! $inside];
        } catch (Throwable $e) {
            Log::warning('SOS area lookup failed', ['exception' => $e::class]);

            return [null, null, false];
        }
    }
}
