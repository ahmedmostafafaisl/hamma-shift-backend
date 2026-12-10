<?php

declare(strict_types=1);

namespace App\Modules\Diary\Services;

/** Display rounding as in M5: kcal and sodium whole numbers, grams one decimal. */
final class DiaryView
{
    public static function round(string $field, mixed $value): int|float|null
    {
        if (! is_numeric($value)) {
            return null;
        }

        return in_array($field, ['energy_kcal', 'sodium_mg'], true) ? (int) round((float) $value) : round((float) $value, 1);
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, int|float|null>
     */
    public static function rounded(array $values): array
    {
        $out = [];

        foreach ($values as $field => $value) {
            $out[$field] = self::round($field, $value);
        }

        return $out;
    }
}
