<?php

declare(strict_types=1);

namespace App\Modules\Nutrition\Http\Resources;

use App\Modules\Nutrition\Models\MenuItem;
use App\Modules\Nutrition\Services\MenuPhoto;
use App\Modules\Nutrition\Services\NutritionView;
use App\Shared\Localization\TranslatedText;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** A dish in the app menu (docs/api/nutrition.md §3); only verified values are shown. @mixin MenuItem */
final class MenuItemResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var MenuItem $item */
        $item = $this->resource;

        return [
            'id' => $item->id,
            'name' => TranslatedText::of($item, 'name'),
            'photo' => MenuPhoto::of($item),
            'is_available' => $item->is_available,
            ...NutritionView::summary($item->currentNutrition),
        ];
    }
}
