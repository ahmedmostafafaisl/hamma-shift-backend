<?php

declare(strict_types=1);

namespace App\Modules\Nutrition\Services;

use App\Modules\Nutrition\Models\NutritionSubmission;
use App\Shared\Localization\TranslatedText;

/** How verified values are shown (docs/api/nutrition.md §3): rounded, with the source label. */
final class NutritionView
{
    /** @return array<string, mixed> */
    public static function summary(?NutritionSubmission $nutrition): array
    {
        if ($nutrition === null) {
            return ['nutrition_status' => 'pending', 'energy_kcal' => null, 'source' => null, 'source_label' => null, 'allergens' => [], 'may_contain' => []];
        }

        return [
            'nutrition_status' => 'verified',
            'energy_kcal' => (int) round((float) $nutrition->energy_kcal),
            'source' => $nutrition->source->value,
            'source_label' => $nutrition->source->label(),
            'allergens' => $nutrition->allergens,
            'may_contain' => $nutrition->may_contain,
        ];
    }

    /** @return array<string, mixed>|null */
    public static function detail(?NutritionSubmission $nutrition): ?array
    {
        if ($nutrition === null) {
            return null;
        }

        $grams = fn (?string $v): ?float => $v === null ? null : round((float) $v, 1);

        return [
            'basis' => $nutrition->basis->value,
            'serving_size' => $nutrition->serving_size === null ? null : (float) $nutrition->serving_size,
            'serving_unit' => $nutrition->serving_unit?->value,
            'serving_label' => TranslatedText::of($nutrition, 'serving_label'),
            'energy_kcal' => (int) round((float) $nutrition->energy_kcal),
            'protein_g' => $grams($nutrition->protein_g),
            'carbohydrate_g' => $grams($nutrition->carbohydrate_g),
            'sugars_g' => $grams($nutrition->sugars_g),
            'fat_g' => $grams($nutrition->fat_g),
            'saturated_fat_g' => $grams($nutrition->saturated_fat_g),
            'fibre_g' => $grams($nutrition->fibre_g),
            'sodium_mg' => $nutrition->sodium_mg === null ? null : (int) round((float) $nutrition->sodium_mg),
            'source' => $nutrition->source->value,
            'source_label' => $nutrition->source->label(),
            'verified_at' => $nutrition->reviewed_at?->toIso8601ZuluString(),
        ];
    }
}
