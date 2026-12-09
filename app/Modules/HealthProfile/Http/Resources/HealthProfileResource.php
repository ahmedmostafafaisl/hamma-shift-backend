<?php

declare(strict_types=1);

namespace App\Modules\HealthProfile\Http\Resources;

use App\Modules\HealthProfile\Models\HealthProfile;
use App\Modules\HealthProfile\Services\BodyMassIndex;
use App\Modules\Identity\Enums\ConsentPurpose;
use App\Modules\Identity\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * docs/api/health-profile.md §5. Every field is null when there is no profile yet.
 *
 * @property array{user: User, profile: HealthProfile|null} $resource
 */
final class HealthProfileResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        ['user' => $user, 'profile' => $profile] = $this->resource;
        $bmi = BodyMassIndex::value($profile?->weight_kg, $profile?->height_cm, $profile?->birth_year);

        return [
            'birth_year' => $profile?->birth_year,
            'sex' => $profile?->sex?->value,
            'weight_kg' => $profile?->weight_kg,
            'height_cm' => $profile?->height_cm,
            'bmi' => $bmi,
            'bmi_category' => BodyMassIndex::category($bmi),
            'conditions' => $profile?->conditions,
            'allergies' => $profile?->allergies,
            'medications' => $profile?->medications,
            'diet_goal' => $profile?->diet_goal,
            'activity_level' => $profile?->activity_level,
            'updated_at' => $profile?->updated_at?->toIso8601ZuluString(),
            'consents' => [
                'health_profile' => $user->hasConsent(ConsentPurpose::HealthProfile),
                'sos_share' => $user->hasConsent(ConsentPurpose::SosShare),
                'emergency_contacts' => $user->hasConsent(ConsentPurpose::EmergencyContacts),
            ],
        ];
    }
}
