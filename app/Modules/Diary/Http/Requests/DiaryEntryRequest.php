<?php

declare(strict_types=1);

namespace App\Modules\Diary\Http\Requests;

use App\Modules\Diary\Enums\EntryKind;
use App\Modules\Diary\Enums\Meal;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Throwable;

/** Log (POST) or change (PATCH) a diary entry, docs/api/diary.md §1 and §4. */
final class DiaryEntryRequest extends FormRequest
{
    /** Upper bounds per serving for typed values (same as M5). */
    public const MAXIMA = [
        'energy_kcal' => 5000, 'protein_g' => 500, 'carbohydrate_g' => 1000, 'sugars_g' => 1000,
        'fat_g' => 500, 'saturated_fat_g' => 500, 'fibre_g' => 200, 'sodium_mg' => 20000,
    ];

    /** Decision D8. */
    public const MAX_DAYS_BACK = 30;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $creating = $this->isMethod('POST');
        $sometimes = $creating ? [] : ['sometimes'];

        $rules = [
            'meal' => [...$sometimes, 'required', Rule::enum(Meal::class)],
            'consumed_at' => ['sometimes', 'nullable', 'date', $this->withinDiaryWindow(...)],
            'servings' => ['sometimes', 'nullable', 'numeric', 'min:0.25', 'max:10', 'multiple_of:0.25'],
            'amount' => ['sometimes', 'nullable', 'numeric', 'min:1', 'max:2000'],
            'name' => ['sometimes', 'string', 'min:1', 'max:150'],
        ];

        if ($creating) {
            $rules += [
                'kind' => ['required', Rule::enum(EntryKind::class)],
                'menu_item_id' => ['required_if:kind,menu_item', 'string', 'size:26'],
                'product_id' => ['required_if:kind,product', 'string', 'size:26'],
            ];
            $rules['name'] = ['required_if:kind,manual', 'string', 'min:1', 'max:150'];
        }

        foreach (self::MAXIMA as $field => $max) {
            $rules[$field] = [$creating && $field === 'energy_kcal' ? 'required_if:kind,manual' : 'sometimes', 'nullable', 'numeric', 'min:0', 'max:'.$max];
        }

        return $rules;
    }

    private function withinDiaryWindow(string $attribute, mixed $value, Closure $fail): void
    {
        try {
            $moment = CarbonImmutable::parse(is_string($value) ? $value : '');
        } catch (Throwable) {
            return;   // the `date` rule reports it
        }

        if ($moment->isAfter(now()->addMinutes(5)) || $moment->isBefore(now()->subDays(self::MAX_DAYS_BACK))) {
            $fail(__('diary::errors.consumed_at_window', ['days' => self::MAX_DAYS_BACK]));
        }
    }
}
