<?php

declare(strict_types=1);

namespace App\Modules\HealthProfile\Services;

use App\Modules\HealthProfile\Models\HealthProfile;
use App\Shared\Contracts\MedicalSummaryProvider;
use App\Shared\Health\HealthAccessLogger;

/** Decision S3: birth year, sex, conditions, allergies, medications. Every read is logged (ADR-007). */
final readonly class HealthMedicalSummary implements MedicalSummaryProvider
{
    public function __construct(private HealthAccessLogger $logger) {}

    public function summaryFor(string $userId, string $reason): ?array
    {
        $profile = HealthProfile::query()->find($userId);

        if ($profile === null) {
            return null;
        }

        $this->logger->record(HealthAccessLogger::ACTOR_SYSTEM, null, $userId, 'health_profile', 'read', $reason, $userId);

        return [
            'birth_year' => $profile->birth_year,
            'sex' => $profile->sex?->value,
            'conditions' => $profile->conditions,
            'allergies' => $profile->allergies,
            'medications' => $profile->medications,
        ];
    }
}
