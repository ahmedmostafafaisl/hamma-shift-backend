<?php

declare(strict_types=1);

namespace App\Modules\Sos\Jobs;

use App\Modules\HealthProfile\Models\EmergencyContact;
use App\Modules\Sos\Models\SosNotification;
use App\Modules\Sos\Models\SosRequest;
use App\Shared\Contracts\SmsSender;
use App\Shared\Queue\Queues;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * One SMS to one contact (ADR-008): retried alone, never sent twice. Name, time and a map link
 * only, in the user's language (S6); never medical data (ADR-007).
 */
final class SendSosSms implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 15;

    /** @var list<int> 5 s, 15 s, 60 s, then every 5 minutes for an hour */
    public array $backoff = [5, 15, 60, 300, 300, 300, 300, 300, 300, 300, 300, 300, 300, 300];

    public function __construct(public readonly int $notificationId)
    {
        $this->onQueue(Queues::CRITICAL);
    }

    public function handle(SmsSender $sms): void
    {
        $row = SosNotification::query()->find($this->notificationId);

        if ($row === null || ! in_array($row->status, ['pending', 'sending'], true)) {
            return;
        }

        $sos = SosRequest::query()->find($row->sos_id);
        $contact = $row->recipient_id === null ? null : EmergencyContact::query()->find($row->recipient_id);

        if ($sos === null || $contact === null) {
            $row->forceFill(['status' => 'skipped'])->save();

            return;
        }

        // Claim the row so a parallel duplicate job cannot send the same SMS. A claim older than
        // two minutes belongs to a worker that died mid-send and may be taken over.
        $claimed = DB::table('sos_notifications')->where('id', $row->id)
            ->where(fn ($q) => $q->where('status', 'pending')
                ->orWhere(fn ($stale) => $stale->where('status', 'sending')->where('updated_at', '<', now()->subMinutes(2))))
            ->update(['status' => 'sending', 'attempts' => $row->attempts + 1, 'updated_at' => now()]);

        if ($claimed !== 1) {
            return;
        }

        try {
            $sms->send($contact->phone, $this->message($sos, $row->event));
        } catch (Throwable $e) {
            DB::table('sos_notifications')->where('id', $row->id)
                ->update(['status' => 'pending', 'last_error_code' => class_basename($e), 'updated_at' => now()]);

            throw $e;   // the queue retries this recipient alone
        }

        DB::table('sos_notifications')->where('id', $row->id)->update(['status' => 'sent', 'last_error_code' => null, 'updated_at' => now()]);
    }

    public function failed(?Throwable $e): void
    {
        DB::table('sos_notifications')->where('id', $this->notificationId)->whereIn('status', ['pending', 'sending'])
            ->update(['status' => 'failed', 'updated_at' => now()]);
    }

    private function message(SosRequest $sos, string $event): string
    {
        $name = $sos->name ?? self::text('sos::messages.someone', [], $sos->locale);

        if ($event === 'closed') {
            return self::text('sos::messages.sms_closed', ['name' => $name], $sos->locale);
        }

        $map = sprintf('https://maps.google.com/?q=%.6F,%.6F', $sos->location->latitude, $sos->location->longitude);

        return self::text('sos::messages.sms_requested', [
            'name' => $name,
            'time' => $sos->created_at->setTimezone('Asia/Riyadh')->format('H:i'),
            'map' => $map,
        ], $sos->locale);
    }

    /** @param  array<string, string>  $replace */
    private static function text(string $key, array $replace, string $locale): string
    {
        $text = __($key, $replace, $locale);

        return is_string($text) ? $text : $key;
    }
}
