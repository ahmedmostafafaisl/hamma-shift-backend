<?php

declare(strict_types=1);

namespace App\Modules\Activity\Services;

use App\Modules\Activity\Models\ActivityDay;
use App\Modules\Activity\Models\ActivitySetting;
use App\Shared\Contracts\UserDataExporter;

/** DL7: activity days per source and the step target. */
final class ActivityExporter implements UserDataExporter
{
    public function section(): string
    {
        return 'activity';
    }

    public function export(string $userId): array
    {
        return [
            'days' => ActivityDay::query()->where('user_id', $userId)->orderBy('date')->orderBy('source')->get()->map(fn (ActivityDay $d): array => [
                'date' => $d->date->toDateString(),
                'source' => $d->source->value,
                'steps' => $d->steps,
                'distance_m' => $d->distance_m,
                'active_kcal' => $d->active_kcal,
                'active_minutes' => $d->active_minutes,
            ])->all(),
            'step_target' => ActivitySetting::query()->find($userId)?->step_target,
        ];
    }
}
