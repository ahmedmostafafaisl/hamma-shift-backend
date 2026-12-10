<?php

declare(strict_types=1);

namespace App\Modules\Diary\Services;

use App\Modules\Diary\Models\DiarySetting;
use App\Shared\Contracts\EnergyProfileProvider;
use App\Shared\Nutrition\EnergyProfile;
use Carbon\CarbonImmutable;

/**
 * Decision D6: the user's target, else Mifflin–St Jeor from the consented profile, else the
 * 2,000 kcal label reference. Computed for the response, never stored. The formula, factors,
 * adjustments and floors await the medical advisor's sign-off.
 */
final readonly class CalorieBudget
{
    public const REFERENCE_KCAL = 2000;

    public const DEFAULT_WATER_ML = 2000;

    private const ACTIVITY_FACTORS = ['sedentary' => 1.2, 'light' => 1.375, 'moderate' => 1.55, 'active' => 1.725];

    private const GOAL_ADJUSTMENT = ['lose_weight' => -500, 'maintain' => 0, 'gain_weight' => 300];

    private const FLOOR = ['female' => 1200, 'male' => 1500];

    public function __construct(private EnergyProfileProvider $profiles) {}

    /** @return array{energy_kcal: int, basis: 'user'|'profile'|'reference'} */
    public function forUser(string $userId, ?DiarySetting $settings = null): array
    {
        $settings ??= DiarySetting::query()->find($userId);

        if ($settings?->calorie_target !== null) {
            return ['energy_kcal' => $settings->calorie_target, 'basis' => 'user'];
        }

        $kcal = self::fromProfile($this->profiles->forUser($userId));

        return $kcal === null
            ? ['energy_kcal' => self::REFERENCE_KCAL, 'basis' => 'reference']
            : ['energy_kcal' => $kcal, 'basis' => 'profile'];
    }

    public static function waterTarget(?DiarySetting $settings): int
    {
        return $settings?->water_target_ml ?? self::DEFAULT_WATER_ML;
    }

    public static function fromProfile(EnergyProfile $p): ?int
    {
        if ($p->birthYear === null || $p->sex === null || $p->weightKg === null || $p->heightCm === null
            || ! isset(self::ACTIVITY_FACTORS[$p->activityLevel ?? ''], self::FLOOR[$p->sex])) {
            return null;
        }

        $age = CarbonImmutable::now(BusinessDay::TIMEZONE)->year - $p->birthYear;

        if ($age < 18) {
            return null;   // adults only; children's needs differ
        }

        $resting = 10 * $p->weightKg + 6.25 * $p->heightCm - 5 * $age + ($p->sex === 'male' ? 5 : -161);
        $total = $resting * self::ACTIVITY_FACTORS[(string) $p->activityLevel] + (self::GOAL_ADJUSTMENT[$p->dietGoal ?? 'maintain'] ?? 0);

        return (int) (round(max($total, self::FLOOR[$p->sex]) / 10) * 10);
    }
}
