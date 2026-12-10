<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Jobs;

use App\Modules\Notifications\Enums\BroadcastStatus;
use App\Modules\Notifications\Enums\PushStatus;
use App\Modules\Notifications\Models\Broadcast;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Notifications\Services\BroadcastAudience;
use App\Modules\Notifications\Services\PushDelivery;
use App\Shared\Queue\Queues;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Str;

/**
 * Broadcast fan-out on the `low` queue (ADR-008): 500 users per job, then the next chunk. The
 * unique (broadcast_id, user_id) index keeps a retried chunk from creating duplicates.
 */
final class SendBroadcastChunk implements ShouldQueue
{
    use Queueable;

    public const CHUNK = 500;

    public int $tries = 1;   // a retry could push twice; the inbox rows are safe either way

    public function __construct(
        public readonly string $broadcastId,
        public readonly ?string $afterUserId = null,
    ) {
        $this->onQueue(Queues::LOW);
    }

    public function handle(BroadcastAudience $audience, PushDelivery $delivery): void
    {
        $broadcast = Broadcast::query()->find($this->broadcastId);

        if ($broadcast === null || $broadcast->status !== BroadcastStatus::Sending) {
            return;   // cancelled or finished
        }

        $userIds = $audience->query($broadcast)
            ->when($this->afterUserId !== null, fn ($q) => $q->where('users.id', '>', $this->afterUserId))
            ->orderBy('users.id')
            ->limit(self::CHUNK)
            ->pluck('users.id')
            ->all();

        $now = now();
        $rows = array_map(fn (string $userId): array => [
            'id' => strtolower((string) Str::ulid()),
            'user_id' => $userId,
            'category' => $broadcast->category->value,
            'type' => 'broadcast',
            'title' => (string) json_encode($broadcast->getTranslations('title'), JSON_UNESCAPED_UNICODE),
            'body' => (string) json_encode($broadcast->getTranslations('body'), JSON_UNESCAPED_UNICODE),
            'link' => $broadcast->link === null ? null : (string) json_encode($broadcast->link),
            'private' => false,
            'broadcast_id' => $broadcast->id,
            'push_status' => PushStatus::Queued->value,
            'created_at' => $now,
        ], $userIds);

        $inserted = $rows === [] ? 0 : Notification::query()->insertOrIgnore($rows);
        $notifications = Notification::query()->where('broadcast_id', $broadcast->id)->whereIn('user_id', $userIds)
            ->where('push_status', PushStatus::Queued->value)->get()->all();
        $counts = $delivery->deliver(array_values($notifications));

        Broadcast::query()->whereKey($broadcast->id)->incrementEach([
            'recipients' => $inserted,
            'pushed' => $counts['pushed'],
            'push_failed' => $counts['failed'],
        ]);

        if (count($userIds) === self::CHUNK) {
            self::dispatch($broadcast->id, $userIds[self::CHUNK - 1]);

            return;
        }

        Broadcast::query()->whereKey($broadcast->id)->where('status', BroadcastStatus::Sending->value)
            ->update(['status' => BroadcastStatus::Sent->value, 'sent_at' => now()]);
    }
}
