<?php

declare(strict_types=1);

namespace App\Modules\HealthProfile\Services;

/** BMI and WHO adult categories. Computed for the response, never stored. */
final class BodyMassIndex
{
    public static function value(?float $weightKg, ?int $heightCm, ?int $birthYear): ?float
    {
        if ($weightKg === null || $heightCm === null || $heightCm <= 0) {
            return null;
        }

        if ($birthYear !== null && (int) now()->year - $birthYear < 18) {
            return null;    // adult categories only
        }

        return round($weightKg / (($heightCm / 100) ** 2), 1);
    }

    public static function category(?float $bmi): ?string
    {
        return match (true) {
            $bmi === null => null,
            $bmi < 18.5 => 'underweight',
            $bmi < 25 => 'normal',
            $bmi < 30 => 'overweight',
            default => 'obese',
        };
    }
}
