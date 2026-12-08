<?php

declare(strict_types=1);

namespace App\Shared\Queue;

/**
 * ADR-008 queue names. Horizon runs `critical` on its own supervisor so emergencies are
 * never stuck behind imports or broadcasts (config/horizon.php).
 */
final class Queues
{
    /** SOS fan-out and anything whose delay could harm a person. */
    public const CRITICAL = 'critical';

    /** OTP, transactional push and SMS. */
    public const HIGH = 'high';

    /** Search indexing, daily summaries, domain event listeners. */
    public const DEFAULT = 'default';

    /** Imports, image processing, data export, account deletion. */
    public const LOW = 'low';

    /** @return list<string> */
    public static function all(): array
    {
        return [self::CRITICAL, self::HIGH, self::DEFAULT, self::LOW];
    }
}
