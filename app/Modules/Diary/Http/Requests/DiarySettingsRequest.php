<?php

declare(strict_types=1);

namespace App\Modules\Diary\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** PUT: both fields are sent; null means automatic. */
final class DiarySettingsRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'calorie_target' => ['present', 'nullable', 'integer', 'min:800', 'max:5000'],
            'water_target_ml' => ['present', 'nullable', 'integer', 'min:500', 'max:5000'],
        ];
    }
}
