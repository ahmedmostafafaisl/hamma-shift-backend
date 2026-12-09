<?php

declare(strict_types=1);

namespace App\Modules\Nutrition\Http\Requests;

final class PhotoRequest extends NutritionFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['file' => ['required', 'file', 'image', 'mimes:jpeg,png,webp', 'max:5120']];
    }
}
