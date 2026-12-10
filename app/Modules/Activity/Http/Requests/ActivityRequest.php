<?php

declare(strict_types=1);

namespace App\Modules\Activity\Http\Requests;

use App\Modules\Activity\Enums\ActivitySource;
use App\Modules\Activity\Models\ActivityDay;
use App\Modules\Activity\Services\ActivityWindow;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Sync (POST), manual day (PUT), range (GET) and disconnect (DELETE), docs/api/activity.md §3. */
final class ActivityRequest extends FormRequest
{
    public const MAX_SYNC_DAYS = 31;

    public const MAX_RANGE_DAYS = 92;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return match (true) {
            $this->routeIs('*activity.sync') => [
                'source' => ['required', Rule::in(ActivitySource::syncable())],
                'days' => ['required', 'array', 'min:1', 'max:'.self::MAX_SYNC_DAYS],
                'days.*' => ['array:date,steps,distance_m,active_kcal,active_minutes'],
                'days.*.date' => ['required', 'date_format:Y-m-d', 'distinct', self::inWindow(...)],
                ...self::measures('days.*.'),
            ],
            $this->routeIs('*activity.manual.update') => self::measures(''),
            $this->routeIs('*activity.days.index') => [
                'from' => ['required', 'date_format:Y-m-d'],
                'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from', function (string $attribute, mixed $value, Closure $fail): void {
                    $from = strtotime((string) $this->input('from'));
                    $to = strtotime(is_string($value) ? $value : '');

                    if ($from !== false && $to !== false && ($to - $from) / 86400 >= self::MAX_RANGE_DAYS) {
                        $fail(__('validation.max.array', ['attribute' => 'days', 'max' => self::MAX_RANGE_DAYS]));
                    }
                }],
            ],
            $this->routeIs('*activity.destroy') => ['source' => ['sometimes', Rule::enum(ActivitySource::class)]],
            default => ['step_target' => ['present', 'nullable', 'integer', 'min:1000', 'max:50000']],
        };
    }

    /** @return array<string, list<string>> */
    private static function measures(string $prefix): array
    {
        $rules = [];

        foreach (ActivityDay::MAXIMA as $measure => $max) {
            $rules[$prefix.$measure] = [$measure === 'steps' ? 'required' : 'nullable', 'integer', 'min:0', 'max:'.$max];
        }

        return $rules;
    }

    private static function inWindow(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 && ! ActivityWindow::contains($value)) {
            $fail(__('activity::errors.date_window', ['days' => ActivityWindow::DAYS_BACK]));
        }
    }
}
