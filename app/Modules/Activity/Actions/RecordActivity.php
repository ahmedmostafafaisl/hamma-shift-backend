<?php

declare(strict_types=1);

namespace App\Modules\Activity\Actions;

use App\Modules\Activity\Enums\ActivitySource;
use App\Modules\Activity\Events\ActivitySynced;
use App\Modules\Activity\Models\ActivityDay;
use App\Modules\Activity\Models\ActivitySetting;
use App\Modules\Identity\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Sync from a health platform and manual values (docs/api/activity.md §3). A day and source is
 * one row; new values replace the old ones (the phone sends running day totals).
 */
final class RecordActivity
{
    /**
     * @param  list<array<string, mixed>>  $days  validated: date and measures
     * @return int days written
     */
    public function record(User $user, ActivitySource $source, array $days): int
    {
        $dates = [];

        DB::transaction(function () use ($user, $source, $days, &$dates): void {
            foreach ($days as $day) {
                $date = (string) $day['date'];
                $values = ['synced_at' => now()];

                foreach (ActivityDay::MEASURES as $measure) {
                    $values[$measure] = isset($day[$measure]) ? (int) $day[$measure] : null;
                }

                ActivityDay::query()->updateOrCreate(
                    ['user_id' => $user->id, 'date' => $date, 'source' => $source->value],
                    $values,
                );
                $dates[] = $date;
            }
        });

        $dates = array_values(array_unique($dates));
        ActivitySynced::dispatch($user->id, $dates);

        return count($dates);
    }

    public function deleteManual(User $user, string $date): void
    {
        ActivityDay::query()->where('user_id', $user->id)->whereDate('date', $date)->where('source', ActivitySource::Manual->value)->delete();
        ActivitySynced::dispatch($user->id, [$date]);
    }

    /** Decision A8: everything, or one source when the user disconnects a health platform. */
    public function deleteAll(User $user, ?ActivitySource $source): void
    {
        ActivityDay::query()->where('user_id', $user->id)
            ->when($source !== null, fn ($q) => $q->where('source', $source?->value))
            ->delete();
    }

    /** Decision A6: null means the default target. */
    public function saveStepTarget(User $user, ?int $target): void
    {
        ActivitySetting::query()->updateOrCreate(['user_id' => $user->id], ['step_target' => $target]);
    }
}
