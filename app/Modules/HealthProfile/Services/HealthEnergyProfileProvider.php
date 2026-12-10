<?php

declare(strict_types=1);

namespace App\Modules\HealthProfile\Services;

use App\Modules\HealthProfile\Models\HealthProfile;
use App\Modules\Identity\Enums\ConsentPurpose;
use App\Modules\Identity\Models\User;
use App\Shared\Contracts\EnergyProfileProvider;
use App\Shared\Nutrition\EnergyProfile;

/** Birth year and sex always; weight, height, activity and goal only with the health_profile consent. */
final class HealthEnergyProfileProvider implements EnergyProfileProvider
{
    public function forUser(string $userId): EnergyProfile
    {
        $profile = HealthProfile::query()->find($userId);

        if ($profile === null) {
            return new EnergyProfile;
        }

        $consented = User::query()->find($userId)?->hasConsent(ConsentPurpose::HealthProfile) === true;

        return new EnergyProfile(
            birthYear: $profile->birth_year,
            sex: $profile->sex?->value,
            weightKg: $consented ? $profile->weight_kg : null,
            heightCm: $consented ? $profile->height_cm : null,
            activityLevel: $consented ? $profile->activity_level : null,
            dietGoal: $consented ? $profile->diet_goal : null,
        );
    }
}
