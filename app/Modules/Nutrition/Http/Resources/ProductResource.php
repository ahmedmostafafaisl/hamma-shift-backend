<?php

declare(strict_types=1);

namespace App\Modules\Nutrition\Http\Resources;

use App\Modules\Nutrition\Models\Product;
use App\Modules\Nutrition\Services\NutritionView;
use App\Shared\Localization\TranslatedText;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** GET /app/products/barcode/{gtin}. @mixin Product */
final class ProductResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var Product $product */
        $product = $this->resource;

        return [
            'id' => $product->id,
            'gtin' => $product->gtin,
            'name' => TranslatedText::of($product, 'name'),
            'brand' => TranslatedText::of($product, 'brand'),
            ...NutritionView::summary($product->currentNutrition),
            'nutrition' => NutritionView::detail($product->currentNutrition),
        ];
    }
}
