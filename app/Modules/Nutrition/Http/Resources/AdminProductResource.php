<?php

declare(strict_types=1);

namespace App\Modules\Nutrition\Http\Resources;

use App\Modules\Nutrition\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Product */
final class AdminProductResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var Product $product */
        $product = $this->resource;

        return [
            'id' => $product->id,
            'gtin' => $product->gtin,
            'name' => $product->getTranslations('name'),
            'brand' => $product->getTranslations('brand') ?: null,
            'is_active' => $product->is_active,
            'current_nutrition' => $product->currentNutrition === null ? null : new SubmissionResource($product->currentNutrition),
            'pending_nutrition' => $this->whenLoaded('pendingNutrition', fn () => $product->pendingNutrition === null ? null : new SubmissionResource($product->pendingNutrition)),
            'created_at' => $product->created_at?->toIso8601ZuluString(),
            'updated_at' => $product->updated_at?->toIso8601ZuluString(),
            'deleted_at' => $product->deleted_at?->toIso8601ZuluString(),
        ];
    }
}
