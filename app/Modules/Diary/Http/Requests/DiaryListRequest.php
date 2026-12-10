<?php

declare(strict_types=1);

namespace App\Modules\Diary\Http\Requests;

use Closure;
use Illuminate\Foundation\Http\FormRequest;

/** History (`filter[from]`, `filter[to]`, cursor) and day ranges (`from`, `to`, max 31 days). */
final class DiaryListRequest extends FormRequest
{
    public const MAX_RANGE_DAYS = 31;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        if ($this->routeIs('*diary.days.index')) {
            return [
                'from' => ['required', 'date_format:Y-m-d'],
                'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from', function (string $attribute, mixed $value, Closure $fail): void {
                    $from = strtotime((string) $this->input('from'));
                    $to = strtotime(is_string($value) ? $value : '');

                    if ($from !== false && $to !== false && ($to - $from) / 86400 >= self::MAX_RANGE_DAYS) {
                        $fail(__('validation.max.array', ['attribute' => 'days', 'max' => self::MAX_RANGE_DAYS]));
                    }
                }],
            ];
        }

        return [
            'filter' => ['sometimes', 'array'],
            'filter.from' => ['sometimes', 'date_format:Y-m-d'],
            'filter.to' => ['sometimes', 'date_format:Y-m-d'],
            'cursor' => ['sometimes', 'nullable', 'string', 'max:300'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ];
    }
}
