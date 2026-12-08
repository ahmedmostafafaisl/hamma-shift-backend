<?php

declare(strict_types=1);

namespace App\Shared\Outbox;

use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Support\Facades\Log;
use LogicException;
use Throwable;

/**
 * Pushes outbox messages to the queue. Push first, then mark as dispatched: if the process
 * dies in between, the message is pushed again later (a duplicate the consumer ignores),
 * never lost.
 */
final class OutboxDispatcher
{
    public function __construct(private readonly Dispatcher $bus) {}

    /** @return class-string<OutboxJob> */
    public function handlerFor(string $type): string
    {
        // Read the whole map: types contain dots ("sos.requested"), which config() would treat as nesting.
        $handlers = config('outbox.handlers', []);
        $handler = is_array($handlers) ? ($handlers[$type] ?? null) : null;

        if (! is_string($handler) || ! is_subclass_of($handler, OutboxJob::class)) {
            throw new LogicException("No outbox handler configured for [{$type}] in config/outbox.php.");
        }

        return $handler;
    }

    public function push(OutboxMessage $message): void
    {
        $handler = $this->handlerFor($message->type);

        $this->bus->dispatch(new $handler($message->id));

        $message->forceFill([
            'status' => OutboxMessage::DISPATCHED,
            'dispatched_at' => now(),
            'attempts' => $message->attempts + 1,
            'last_error' => null,
        ])->save();
    }

    /** After-commit fast path: never throws, the relay is the safety net. */
    public function pushQuietly(int $messageId): void
    {
        try {
            $message = OutboxMessage::query()->find($messageId);

            if ($message !== null && $message->status === OutboxMessage::PENDING) {
                $this->push($message);
            }
        } catch (Throwable $e) {
            Log::warning('Outbox fast-path dispatch failed; the relay will retry.', [
                'outbox_message_id' => $messageId,
                'error' => $e::class,
            ]);
        }
    }
}
