<?php

declare(strict_types=1);

namespace App\Modules\Outlets\Http\Requests;

use App\Modules\Outlets\Models\Branch;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Weekly hours (PUT, whole week) and dated exceptions. Times are HH:MM business time; a closing
 * time earlier than the opening time means after midnight. Intervals of one day must not overlap.
 */
final class BranchHoursRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', Branch::class) === true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        if ($this->routeIs('*.hours.update')) {
            return [
                'is_open_24h' => ['sometimes', 'boolean'],
                'hours' => ['present', 'array', 'max:21'],
                'hours.*' => ['array:day_of_week,opens_at,closes_at'],
                'hours.*.day_of_week' => ['required', 'integer', 'between:0,6'],
                'hours.*.opens_at' => ['required', 'date_format:H:i'],
                'hours.*.closes_at' => ['required', 'date_format:H:i'],
            ];
        }

        $required = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            'starts_on' => [$required, 'date_format:Y-m-d'],
            'ends_on' => [$required, 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'label' => ['sometimes', 'nullable', 'array:ar,en'],
            'label.ar' => ['required_with:label', 'string', 'max:100'],
            'label.en' => ['required_with:label', 'string', 'max:100'],
            'is_closed' => ['sometimes', 'boolean'],
            'hours' => [$this->isMethod('POST') ? 'required_unless:is_closed,true' : 'sometimes', 'nullable', 'array', 'max:3'],
            'hours.*' => ['array:opens_at,closes_at'],
            'hours.*.opens_at' => ['required', 'date_format:H:i'],
            'hours.*.closes_at' => ['required', 'date_format:H:i'],
        ];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            /** @var array<int, array{day_of_week?: int, opens_at: string, closes_at: string}> $hours */
            $hours = $this->input('hours') ?? [];
            $byDay = [];

            foreach ($hours as $index => $interval) {
                if ($interval['opens_at'] === $interval['closes_at']) {
                    $validator->errors()->add("hours.{$index}.closes_at", self::message('same_time'));

                    return;
                }

                $close = $interval['closes_at'] < $interval['opens_at'] ? '24:00' : $interval['closes_at'];
                $byDay[(int) ($interval['day_of_week'] ?? 0)][] = [$interval['opens_at'], $close];
            }

            foreach ($byDay as $intervals) {
                usort($intervals, fn (array $a, array $b): int => strcmp($a[0], $b[0]));

                for ($i = 1, $n = count($intervals); $i < $n; $i++) {
                    if ($intervals[$i][0] < $intervals[$i - 1][1]) {
                        $validator->errors()->add('hours', self::message('hours_overlap'));

                        return;
                    }
                }
            }
        }];
    }

    private static function message(string $key): string
    {
        $text = __('outlets::validation.'.$key);

        return is_string($text) ? $text : $key;
    }
}
