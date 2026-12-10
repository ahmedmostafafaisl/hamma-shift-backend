<?php

declare(strict_types=1);

namespace App\Modules\Sos\Jobs;

use App\Modules\Sos\Models\SosNotification;
use App\Modules\Sos\Models\SosRequest;
use App\Shared\Contracts\PushSender;
use App\Shared\Contracts\PushTokenRegistry;
use App\Shared\Notifications\PushMessage;
use App\Shared\Queue\Queues;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** One push to one of the user's phones about their SOS (critical queue, tracked per device). */
final class SendSosPush implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [5, 15, 60, 300];

    public function __construct(public readonly int $notificationId)
    {
        $this->onQueue(Queues::CRITICAL);
    }

    public function handle(PushSender $sender, PushTokenRegistry $tokens): void
    {
        $row = SosNotification::query()->find($this->notificationId);

        if ($row === null || $row->status !== 'pending') {
            return;
        }

        $sos = SosRequest::query()->find($row->sos_id);
        $target = null;

        foreach ($sos?->user_id === null ? [] : $tokens->targetsFor([$sos->user_id]) as $candidate) {
            if ($candidate->deviceId === $row->recipient_id) {
                $target = $candidate;
            }
        }

        if ($sos === null || $target === null) {
            $row->forceFill(['status' => 'skipped'])->save();

            return;
        }

        $key = $row->event === 'acknowledged' ? 'acknowledged' : 'closed';
        $result = $sender->send([new PushMessage(
            $target->deviceId,
            $target->platform,
            $target->token,
            self::text("sos::messages.push_{$key}_title", $sos->locale),
            self::text("sos::messages.push_{$key}_body", $sos->locale),
            ['sos_request_id' => $sos->id, 'status' => $sos->status->value],
        )])[0] ?? null;

        $attempts = $row->attempts + 1;

        if ($result !== null && $result->delivered) {
            DB::table('sos_notifications')->where('id', $row->id)->update(['status' => 'sent', 'attempts' => $attempts, 'updated_at' => now()]);

            return;
        }

        if ($result !== null && $result->tokenInvalid) {
            $tokens->forget($target->deviceId);
            DB::table('sos_notifications')->where('id', $row->id)->update(['status' => 'failed', 'attempts' => $attempts, 'last_error_code' => $result->errorCode, 'updated_at' => now()]);

            return;
        }

        DB::table('sos_notifications')->where('id', $row->id)->update(['attempts' => $attempts, 'last_error_code' => $result?->errorCode, 'updated_at' => now()]);

        throw new RuntimeException('SOS push not delivered; retrying.');
    }

    private static function text(string $key, string $locale): string
    {
        $text = __($key, [], $locale);

        return is_string($text) ? $text : $key;
    }
}
