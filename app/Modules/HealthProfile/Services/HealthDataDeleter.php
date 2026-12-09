<?php

declare(strict_types=1);

namespace App\Modules\HealthProfile\Services;

use App\Modules\HealthProfile\Models\EmergencyContact;
use App\Modules\HealthProfile\Models\HealthProfile;
use App\Shared\Health\HealthAccessLogger;

/** Deletes this module's data for one user and records it in the health access log (ADR-007). */
final readonly class HealthDataDeleter
{
    public const CATEGORY = 'health_profile';

    public function __construct(private HealthAccessLogger $accessLog) {}

    /** Clears every health-key field; birth year and sex stay (decision H7). */
    public function deleteHealthFields(string $userId, string $actorType, ?string $actorId, string $reason): void
    {
        $profile = HealthProfile::query()->find($userId);

        if ($profile === null) {
            return;
        }

        $profile->forceFill(array_fill_keys(HealthProfile::HEALTH_FIELDS, null) + ['health_updated_at' => now()])->save();
        $this->accessLog->record($actorType, $actorId, $userId, self::CATEGORY, 'delete', $reason, $userId);
    }

    /** Removes the whole profile row. */
    public function deleteProfile(string $userId, string $actorType, ?string $actorId, string $reason): void
    {
        if (HealthProfile::query()->whereKey($userId)->delete() > 0) {
            $this->accessLog->record($actorType, $actorId, $userId, self::CATEGORY, 'delete', $reason, $userId);
        }
    }

    public function deleteEmergencyContacts(string $userId): void
    {
        EmergencyContact::query()->where('user_id', $userId)->delete();
    }
}
