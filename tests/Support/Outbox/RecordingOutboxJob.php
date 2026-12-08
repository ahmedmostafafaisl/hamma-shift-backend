<?php

declare(strict_types=1);

namespace Tests\Support\Outbox;

use App\Shared\Outbox\OutboxJob;
use App\Shared\Outbox\OutboxMessage;
use App\Shared\Queue\Queues;
use RuntimeException;

/** Test-only outbox consumer that counts how often it really processed a message. */
final class RecordingOutboxJob extends OutboxJob
{
    public static int $processed = 0;

    public static bool $fail = false;

    public static function queueName(): string
    {
        return Queues::CRITICAL;
    }

    protected function process(OutboxMessage $message): void
    {
        if (self::$fail) {
            throw new RuntimeException('consumer failed');
        }

        self::$processed++;
    }
}
