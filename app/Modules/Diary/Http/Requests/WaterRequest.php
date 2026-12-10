<?php

declare(strict_types=1);

namespace App\Modules\Diary\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class WaterRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'amount_ml' => ['required', 'integer', 'min:50', 'max:2000'],
            'consumed_at' => ['sometimes', 'nullable', 'date', 'after_or_equal:'.now()->subDays(DiaryEntryRequest::MAX_DAYS_BACK)->toIso8601String(), 'before_or_equal:'.now()->addMinutes(5)->toIso8601String()],
        ];
    }
}
