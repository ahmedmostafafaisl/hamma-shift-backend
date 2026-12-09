<?php

declare(strict_types=1);

namespace App\Modules\Nutrition\Http\Resources;

use App\Modules\Nutrition\Models\MenuItem;
use App\Modules\Nutrition\Services\MenuPhoto;
use App\Modules\Nutrition\Services\NutritionView;
use App\Shared\Localization\TranslatedText;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** GET /app/menu-items/{id}: the dish with every verified nutrient. @mixin MenuItem */
final class MenuItemDetailResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var MenuItem $item */
        $item = $this->resource;

        return [
            'id' => $item->id,
            'outlet_id' => $item->outlet_id,
            'name' => TranslatedText::of($item, 'name'),
            'description' => TranslatedText::of($item, 'description'),
            'photo' => MenuPhoto::of($item),
            'is_available' => $item->is_available,
            ...NutritionView::summary($item->currentNutrition),
            'nutrition' => NutritionView::detail($item->currentNutrition),
        ];
    }
}
