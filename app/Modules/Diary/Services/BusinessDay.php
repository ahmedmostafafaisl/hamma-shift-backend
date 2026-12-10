<?php

declare(strict_types=1);

namespace App\Modules\Diary\Services;

use Carbon\CarbonImmutable;
use DateTimeInterface;

/** ADR-006: daily totals use the Asia/Riyadh day. */
final class BusinessDay
{
    public const TIMEZONE = 'Asia/Riyadh';

    public static function of(DateTimeInterface $moment): string
    {
        return CarbonImmutable::instance($moment)->setTimezone(self::TIMEZONE)->toDateString();
    }

    public static function today(): string
    {
        return self::of(CarbonImmutable::now());
    }
}
