<?php

declare(strict_types=1);

namespace App\Integrations\Nutrition;

use App\Shared\Contracts\ProductNutritionLookup;
use App\Shared\Nutrition\ProductNutritionData;

/** Placeholder until the barcode data vendor (ADR-008) is chosen: finds nothing. */
final class NullProductNutritionLookup implements ProductNutritionLookup
{
    public function find(string $gtin): ?ProductNutritionData
    {
        return null;
    }
}
