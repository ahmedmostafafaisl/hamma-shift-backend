<?php

declare(strict_types=1);

namespace App\Shared\Nutrition;

/**
 * What the diary's calorie budget needs from the health profile (docs/api/diary.md §3). Health-key
 * fields are null unless the user has the health_profile consent.
 */
final readonly class EnergyProfile
{
    public function __construct(
        public ?int $birthYear = null,
        public ?string $sex = null,              // male | female
        public ?float $weightKg = null,
        public ?int $heightCm = null,
        public ?string $activityLevel = null,    // sedentary | light | moderate | active
        public ?string $dietGoal = null,         // lose_weight | maintain | gain_weight
    ) {}
}
