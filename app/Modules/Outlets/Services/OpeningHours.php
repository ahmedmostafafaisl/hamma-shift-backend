<?php

declare(strict_types=1);

namespace App\Modules\Outlets\Services;

use App\Modules\Outlets\Enums\BranchStatus;
use App\Modules\Outlets\Models\Branch;
use App\Modules\Outlets\Models\BranchHourException;
use Carbon\CarbonImmutable;

/**
 * Decision O6: is a branch open now, and until when. Times are business time (Asia/Riyadh).
 * A dated exception replaces the weekly hours for its days; an interval whose closing time is not
 * after its opening time runs past midnight into the next day.
 *
 * Needs `hours` and `hourExceptions` loaded (call with() before) to avoid extra queries.
 */
final class OpeningHours
{
    public const TIMEZONE = 'Asia/Riyadh';

    /**
     * @return array{open_now: bool, closes_at: string|null, today: list<array{opens_at: string, closes_at: string}>, exception: BranchHourException|null}
     */
    public function status(Branch $branch, ?CarbonImmutable $now = null): array
    {
        $now = ($now ?? CarbonImmutable::now())->setTimezone(self::TIMEZONE);
        $today = $now->startOfDay();
        [$todayIntervals, $exception] = $this->schedule($branch, $today);

        $result = ['open_now' => false, 'closes_at' => null, 'today' => $todayIntervals, 'exception' => $exception];

        if ($branch->status !== BranchStatus::Active) {
            return $result;
        }

        if ($branch->is_open_24h) {
            return ['open_now' => true] + $result;
        }

        [$yesterdayIntervals] = $this->schedule($branch, $today->subDay());
        $candidates = [];

        foreach ($todayIntervals as $interval) {
            $candidates[] = $this->span($today, $interval);
        }

        foreach ($yesterdayIntervals as $interval) {
            if ($interval['closes_at'] <= $interval['opens_at']) {
                $candidates[] = $this->span($today->subDay(), $interval);
            }
        }

        foreach ($candidates as [$start, $end]) {
            if ($now->gte($start) && $now->lt($end)) {
                return ['open_now' => true, 'closes_at' => $end->format('H:i')] + $result;
            }
        }

        return $result;
    }

    /**
     * Intervals that apply on a date: the latest exception covering it, otherwise the weekly hours.
     *
     * @return array{0: list<array{opens_at: string, closes_at: string}>, 1: BranchHourException|null}
     */
    public function schedule(Branch $branch, CarbonImmutable $date): array
    {
        $day = $date->toDateString();

        $exception = $branch->hourExceptions
            ->filter(fn (BranchHourException $e): bool => $e->starts_on->toDateString() <= $day && $e->ends_on->toDateString() >= $day)
            ->sortByDesc('id')
            ->first();

        if ($exception !== null) {
            return [$exception->is_closed ? [] : self::clean($exception->hours ?? []), $exception];
        }

        $weekly = [];
        foreach ($branch->hours as $hour) {
            if ($hour->day_of_week === $date->dayOfWeek) {
                $weekly[] = ['opens_at' => substr($hour->opens_at, 0, 5), 'closes_at' => substr($hour->closes_at, 0, 5)];
            }
        }

        return [$weekly, null];
    }

    /**
     * @param  array{opens_at: string, closes_at: string}  $interval
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function span(CarbonImmutable $day, array $interval): array
    {
        $start = $day->setTimeFromTimeString($interval['opens_at']);
        $end = $day->setTimeFromTimeString($interval['closes_at']);

        return [$start, $end->lte($start) ? $end->addDay() : $end];
    }

    /**
     * @param  array<mixed>  $hours
     * @return list<array{opens_at: string, closes_at: string}>
     */
    private static function clean(array $hours): array
    {
        $clean = [];
        foreach ($hours as $interval) {
            if (is_array($interval) && is_string($interval['opens_at'] ?? null) && is_string($interval['closes_at'] ?? null)) {
                $clean[] = ['opens_at' => substr($interval['opens_at'], 0, 5), 'closes_at' => substr($interval['closes_at'], 0, 5)];
            }
        }

        return $clean;
    }
}
