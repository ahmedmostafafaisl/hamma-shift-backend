<?php

declare(strict_types=1);

namespace App\Shared\Outbox;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

/**
 * Base for every job that handles an outbox message (ADR-008).
 *
 * Delivery is at-least-once: the fast path and the relay may both push the same message.
 * This base makes processing exactly-once per consumer: it records the message ID in
 * outbox_consumptions in the same transaction as process(); a second delivery finds the
 * record and does nothing. If process() throws, nothing is recorded and the queue retries.
 *
 * Side effects outside the database (SMS, push) must also be idempotent on their own,
 * e.g. per-recipient tracking in sos_notifications (SOS module).
 */
abstract class OutboxJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 10;

    /** @var list<int> seconds between retries */
    public array $backoff = [1, 5, 10, 30, 60];

    final public function __construct(public readonly int $outboxMessageId)
    {
        $this->onQueue(static::queueName());
    }

    /** One of App\Shared\Queue\Queues. */
    abstract public static function queueName(): string;

    abstract protected function process(OutboxMessage $message): void;

    final public function handle(): void
    {
        $message = OutboxMessage::query()->find($this->outboxMessageId);

        if ($message === null) {
            return;   // pruned long ago; nothing to do
        }

        try {
            DB::transaction(function () use ($message): void {
                DB::table('outbox_consumptions')->insert([
                    'outbox_message_id' => $message->id,
                    'consumer' => static::class,
                    'created_at' => now(),
                ]);

                $this->process($message);
            });
        } catch (UniqueConstraintViolationException) {
            // Already processed by this consumer: duplicate delivery, ignore.
        }
    }
}
