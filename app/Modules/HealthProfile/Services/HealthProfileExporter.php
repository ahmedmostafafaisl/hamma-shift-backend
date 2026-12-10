<?php

declare(strict_types=1);

namespace App\Modules\HealthProfile\Services;

use App\Modules\HealthProfile\Models\EmergencyContact;
use App\Modules\HealthProfile\Models\HealthProfile;
use App\Shared\Contracts\UserDataExporter;
use App\Shared\Health\HealthAccessLogger;

/** DL7: the health profile and emergency contacts. Reading health data for it is logged (export). */
final readonly class HealthProfileExporter implements UserDataExporter
{
    public function __construct(private HealthAccessLogger $logger) {}

    public function section(): string
    {
        return 'health_profile';
    }

    public function export(string $userId): array
    {
        $profile = HealthProfile::query()->find($userId);

        if ($profile !== null) {
            $this->logger->record(HealthAccessLogger::ACTOR_SYSTEM, null, $userId, 'health_profile', 'export', 'data_export', $userId);
        }

        return [
            'profile' => $profile === null ? null : [
                'birth_year' => $profile->birth_year,
                'sex' => $profile->sex?->value,
                'weight_kg' => $profile->weight_kg,
                'height_cm' => $profile->height_cm,
                'conditions' => $profile->conditions,
                'allergies' => $profile->allergies,
                'medications' => $profile->medications,
                'diet_goal' => $profile->diet_goal,
                'activity_level' => $profile->activity_level,
                'health_updated_at' => $profile->health_updated_at?->toIso8601ZuluString(),
            ],
            'emergency_contacts' => EmergencyContact::query()->where('user_id', $userId)->orderBy('position')->get()
                ->map(fn (EmergencyContact $c): array => ['name' => $c->name, 'phone' => $c->phone, 'relationship' => $c->relationship->value])->all(),
        ];
    }
}
