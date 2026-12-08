<?php

declare(strict_types=1);

namespace App\Shared\Outbox;

use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * ADR-008: record a critical event in the SAME transaction as the data that caused it.
 *
 *   DB::transaction(function () use ($outbox, $sos) {
 *       $sos->save();
 *       $outbox->record('sos.requested', 'sos_request', $sos->id, ['sos_request_id' => $sos->id]);
 *   });
 *
 * After the transaction commits the message is pushed to the queue at once (fast path).
 * If that fails (Redis down, process killed), `outbox:relay` delivers it within seconds.
 */
final class Outbox
{
    public function __construct(private readonly OutboxDispatcher $dispatcher) {}

    /**
     * @param  array<string, string|int|float|bool|null>  $payload  IDs and flags only — never personal or health data
     */
    public function record(string $type, string $aggregateType, string|int $aggregateId, array $payload = []): OutboxMessage
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Outbox messages must be recorded inside the transaction that changes the data.');
        }

        $this->dispatcher->handlerFor($type);   // fail now, not later, if the type has no handler

        $message = OutboxMessage::query()->create([
            'type' => $type,
            'aggregate_type' => $aggregateType,
            'aggregate_id' => (string) $aggregateId,
            'payload' => $payload,
            'status' => OutboxMessage::PENDING,
            'attempts' => 0,
            'available_at' => now()->addSeconds((int) config('outbox.relay_after_seconds', 5)),
        ]);

        DB::afterCommit(fn () => $this->dispatcher->pushQuietly($message->id));

        return $message;
    }
}
