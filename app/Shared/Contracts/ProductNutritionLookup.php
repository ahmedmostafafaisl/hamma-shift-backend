<?php

declare(strict_types=1);

namespace App\Shared\Contracts;

use App\Shared\Nutrition\ProductNutritionData;

/**
 * ADR-008 Phase 1 contract: nutrition for a barcode from an external source. The vendor and its
 * licence are not chosen yet; until then the bound adapter finds nothing.
 */
interface ProductNutritionLookup
{
    /** @param  string  $gtin  GTIN-14 */
    public function find(string $gtin): ?ProductNutritionData;
}
