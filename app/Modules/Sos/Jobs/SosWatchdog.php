<?php

declare(strict_types=1);

namespace App\Modules\Sos\Jobs;

use App\Modules\Sos\Enums\SosStatus;
use App\Modules\Sos\Models\SosRequest;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/** Decision S7: every 30 seconds, a critical alert when an SOS waits unacknowledged over 2 minutes. */
final class SosWatchdog implements ShouldQueue
{
    use Queueable;

    public const ALERT_AFTER_SECONDS = 120;

    public function handle(): void
    {
        $waiting = SosRequest::query()->where('status', SosStatus::Open->value)
            ->where('created_at', '<', now()->subSeconds(self::ALERT_AFTER_SECONDS))
            ->pluck('id')->all();

        if ($waiting !== []) {
            Log::critical('SOS requests waiting for an operator', ['count' => count($waiting), 'sos_request_ids' => array_slice($waiting, 0, 20)]);
        }
    }
}
