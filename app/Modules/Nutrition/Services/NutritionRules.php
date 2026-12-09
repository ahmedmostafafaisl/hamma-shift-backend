<?php

declare(strict_types=1);

namespace App\Modules\Nutrition\Services;

/**
 * Decision N8: sanity checks on every submission. Breaking one is a validation error unless the
 * submission carries an override reason (shown to reviewers in the queue).
 */
final class NutritionRules
{
    /** Upper bounds per field (per serving or per 100 g/ml). */
    public const MAXIMA = [
        'energy_kcal' => 5000, 'protein_g' => 500, 'carbohydrate_g' => 1000, 'sugars_g' => 1000,
        'fat_g' => 500, 'saturated_fat_g' => 500, 'fibre_g' => 200, 'sodium_mg' => 20000,
    ];

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, string> field => message
     */
    public function problems(array $values): array
    {
        $num = fn (string $key): ?float => is_numeric($values[$key] ?? null) ? (float) $values[$key] : null;
        $problems = [];

        [$protein, $carbs, $fat, $energy] = [$num('protein_g'), $num('carbohydrate_g'), $num('fat_g'), $num('energy_kcal')];

        if ($energy !== null && $protein !== null && $carbs !== null && $fat !== null) {
            $expected = 4 * $protein + 4 * $carbs + 9 * $fat;
            $tolerance = max(30, 0.2 * $expected);

            if (abs($energy - $expected) > $tolerance) {
                $problems['energy_kcal'] = self::message('energy_mismatch', ['expected' => (string) (int) round($expected)]);
            }
        }

        if ($num('sugars_g') !== null && $carbs !== null && $num('sugars_g') > $carbs) {
            $problems['sugars_g'] = self::message('sugars_above_carbs');
        }

        if ($num('saturated_fat_g') !== null && $fat !== null && $num('saturated_fat_g') > $fat) {
            $problems['saturated_fat_g'] = self::message('saturated_above_fat');
        }

        return $problems;
    }

    /** @param  array<string, string>  $replace */
    private static function message(string $key, array $replace = []): string
    {
        $text = __('nutrition::validation.'.$key, $replace);

        return is_string($text) ? $text : $key;
    }
}
