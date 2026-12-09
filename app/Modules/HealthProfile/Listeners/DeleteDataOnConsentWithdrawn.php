<?php

declare(strict_types=1);

namespace App\Modules\HealthProfile\Listeners;

use App\Modules\HealthProfile\Services\HealthDataDeleter;
use App\Modules\Identity\Enums\ConsentPurpose;
use App\Modules\Identity\Events\ConsentWithdrawn;
use App\Shared\Health\HealthAccessLogger;

/**
 * ADR-007 withdrawal effects, run synchronously inside the withdrawal transaction (never queued):
 * health_profile → health fields deleted at once; emergency_contacts → contacts deleted at once.
 */
final readonly class DeleteDataOnConsentWithdrawn
{
    public function __construct(private HealthDataDeleter $deleter) {}

    public function handle(ConsentWithdrawn $event): void
    {
        match ($event->purpose) {
            ConsentPurpose::HealthProfile => $this->deleter->deleteHealthFields(
                $event->userId, HealthAccessLogger::ACTOR_USER, $event->userId, 'consent_withdrawn',
            ),
            ConsentPurpose::EmergencyContacts => $this->deleter->deleteEmergencyContacts($event->userId),
            default => null,
        };
    }
}
