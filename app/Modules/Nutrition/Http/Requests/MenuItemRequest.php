<?php

declare(strict_types=1);

namespace App\Modules\Nutrition\Http\Requests;

/** Menu item fields (values are submitted separately). */
final class MenuItemRequest extends NutritionFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'section_id' => ['sometimes', 'nullable', 'string', 'size:26'],
            'external_ref' => ['sometimes', 'nullable', 'string', 'max:64'],
            'is_available' => ['sometimes', 'boolean'],
        ] + $this->translatable('name', true, 150) + $this->translatable('description', false, 2000);
    }
}
