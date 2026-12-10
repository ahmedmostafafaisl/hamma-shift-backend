<?php

declare(strict_types=1);

namespace App\Modules\Activity\Services;

use Carbon\CarbonImmutable;

/** Decision A4: the last 30 days up to tomorrow (time zones), counted on the Riyadh calendar. */
final class ActivityWindow
{
    public const DAYS_BACK = 30;

    public static function contains(string $date): bool
    {
        $today = CarbonImmutable::now('Asia/Riyadh')->startOfDay();
        $day = CarbonImmutable::createFromFormat('!Y-m-d', $date, 'Asia/Riyadh');

        return $day !== null && $day->betweenIncluded($today->subDays(self::DAYS_BACK), $today->addDay());
    }
}
