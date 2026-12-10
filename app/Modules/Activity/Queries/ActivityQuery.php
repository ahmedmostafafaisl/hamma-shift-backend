<?php

declare(strict_types=1);

namespace App\Modules\Activity\Queries;

use App\Modules\Activity\Models\ActivityDay;
use App\Modules\Activity\Models\ActivitySetting;
use Carbon\CarbonImmutable;

/**
 * Owner reads (docs/api/activity.md §3). Decision A5: per measure, the highest value among the
 * day's sources, never the sum.
 */
final class ActivityQuery
{
    /** @return list<array<string, mixed>> one row per day from $from to $to, empty days as zero */
    public function days(string $userId, string $from, string $to): array
    {
        $rows = ActivityDay::query()->where('user_id', $userId)
            ->whereDate('date', '>=', $from)->whereDate('date', '<=', $to)
            ->orderBy('date')->orderBy('source')->get()
            ->groupBy(fn (ActivityDay $d): string => $d->date->toDateString());

        $target = $this->stepTarget($userId);
        $days = [];

        for ($day = CarbonImmutable::parse($from); $day->lte(CarbonImmutable::parse($to)); $day = $day->addDay()) {
            $key = $day->toDateString();
            /** @var list<ActivityDay> $sources */
            $sources = array_values(($rows[$key] ?? collect())->all());
            $days[] = self::merge($key, $sources, $target);
        }

        return $days;
    }

    public function stepTarget(string $userId): int
    {
        return ActivitySetting::query()->find($userId)?->step_target ?? ActivitySetting::DEFAULT_STEP_TARGET;
    }

    /**
     * @param  list<ActivityDay>  $sources
     * @return array<string, mixed>
     */
    private static function merge(string $date, array $sources, int $target): array
    {
        $day = ['date' => $date];
        $from = [];

        foreach (ActivityDay::MEASURES as $measure) {
            $best = null;

            foreach ($sources as $source) {
                $value = $source->getAttribute($measure);

                if (is_int($value) && ($best === null || $value > $best)) {
                    $best = $value;
                    $from[$measure] = $source->source->value;
                }
            }

            $day[$measure] = $best ?? ($measure === 'steps' ? 0 : null);
            $from[$measure] ??= null;
        }

        $day['sources'] = $from;
        $day['step_target'] = $target;
        $day['progress'] = round(((int) $day['steps']) / max(1, $target), 2);

        return $day;
    }
}
