<?php

declare(strict_types=1);

namespace App\Modules\Nutrition\Http\Requests;

/** Section create/rename, or the section order (`ids`). */
final class MenuSectionRequest extends NutritionFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        if ($this->routeIs('*.menu-sections.order')) {
            return ['ids' => ['present', 'array', 'max:200'], 'ids.*' => ['string', 'distinct']];
        }

        return $this->translatable('name', true, 100);
    }
}
