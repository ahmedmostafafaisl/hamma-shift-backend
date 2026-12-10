<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Jobs;

use App\Modules\Notifications\Enums\PushStatus;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Notifications\Services\PushDelivery;
use App\Shared\Queue\Queues;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Transactional push on the `high` queue (ADR-008). Receives an ID only. */
final class SendNotificationPush implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 60];

    public function __construct(public readonly string $notificationId)
    {
        $this->onQueue(Queues::HIGH);
    }

    public function handle(PushDelivery $delivery): void
    {
        $notification = Notification::query()->find($this->notificationId);

        if ($notification === null || $notification->push_status !== PushStatus::Queued) {
            return;   // deleted, or already handled
        }

        $delivery->deliver([$notification]);
    }
}
