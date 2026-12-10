<?php

declare(strict_types=1);

namespace App\Modules\Activity\Enums;

/** Decision A2. */
enum ActivitySource: string
{
    case AppleHealth = 'apple_health';
    case HealthConnect = 'health_connect';
    case Manual = 'manual';

    /** @return list<string> sources a phone may sync (manual values use their own endpoint) */
    public static function syncable(): array
    {
        return [self::AppleHealth->value, self::HealthConnect->value];
    }
}
