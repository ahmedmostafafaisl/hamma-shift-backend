<?php

declare(strict_types=1);

namespace App\Modules\Nutrition\Http\Resources;

use App\Modules\Nutrition\Models\MenuSection;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Dashboard menu section. @mixin MenuSection */
final class MenuSectionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var MenuSection $section */
        $section = $this->resource;

        return [
            'id' => $section->id,
            'outlet_id' => $section->outlet_id,
            'name' => $section->getTranslations('name'),
            'position' => $section->position,
        ];
    }
}
