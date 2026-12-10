<?php

declare(strict_types=1);

namespace App\Modules\Sos\Enums;

/** docs/api/sos.md §1 (decision S5). */
enum SosStatus: string
{
    case Open = 'open';
    case Acknowledged = 'acknowledged';
    case Resolved = 'resolved';
    case Referred = 'referred';
    case FalseAlarm = 'false_alarm';
    case Cancelled = 'cancelled';

    public function isActive(): bool
    {
        return $this === self::Open || $this === self::Acknowledged;
    }

    /** @return list<string> */
    public static function activeValues(): array
    {
        return [self::Open->value, self::Acknowledged->value];
    }

    /** @return list<string> outcomes an operator may close with */
    public static function outcomes(): array
    {
        return [self::Resolved->value, self::Referred->value, self::FalseAlarm->value];
    }
}
