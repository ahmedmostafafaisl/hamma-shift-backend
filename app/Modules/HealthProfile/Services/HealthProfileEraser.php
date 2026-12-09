<?php

declare(strict_types=1);

namespace App\Modules\HealthProfile\Services;

use App\Shared\Contracts\UserDataEraser;
use App\Shared\Health\HealthAccessLogger;

/** ADR-007 account deletion: removes this module's data. Idempotent. */
final readonly class HealthProfileEraser implements UserDataEraser
{
    public function __construct(private HealthDataDeleter $deleter) {}

    public function erase(string $userId): void
    {
        $this->deleter->deleteProfile($userId, HealthAccessLogger::ACTOR_SYSTEM, null, 'account_deletion');
        $this->deleter->deleteEmergencyContacts($userId);
    }
}
