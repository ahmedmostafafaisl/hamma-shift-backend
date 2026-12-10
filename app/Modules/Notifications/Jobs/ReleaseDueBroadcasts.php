<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Jobs;

use App\Modules\Notifications\Enums\BroadcastStatus;
use App\Modules\Notifications\Models\Broadcast;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Every minute (routes/console.php): starts scheduled broadcasts that are due. */
final class ReleaseDueBroadcasts implements ShouldQueue
{
    use Queueable;

    public function handle(): void
    {
        $due = Broadcast::query()->where('status', BroadcastStatus::Scheduled->value)->where('scheduled_at', '<=', now())->pluck('id');

        foreach ($due as $id) {
            // Claim it atomically, so two schedulers never start the same broadcast.
            $claimed = Broadcast::query()->whereKey($id)->where('status', BroadcastStatus::Scheduled->value)
                ->update(['status' => BroadcastStatus::Sending->value]);

            if ($claimed === 1) {
                SendBroadcastChunk::dispatch((string) $id);
            }
        }
    }
}
