<?php

declare(strict_types=1);

namespace App\Shared\Nutrition;

/** What a barcode data vendor returns (ADR-008). Values per 100 g / 100 ml; null = unknown. */
final readonly class ProductNutritionData
{
    /**
     * @param  array{ar?: string, en?: string}  $name
     * @param  array{ar?: string, en?: string}|null  $brand
     * @param  array<string, float|null>  $nutrients  keys: energy_kcal, protein_g, carbohydrate_g, sugars_g, fat_g, saturated_fat_g, fibre_g, sodium_mg
     * @param  list<string>  $allergens  Allergen codes
     */
    public function __construct(
        public string $gtin,
        public array $name,
        public ?array $brand,
        public string $basis,
        public array $nutrients,
        public array $allergens = [],
    ) {}
}
