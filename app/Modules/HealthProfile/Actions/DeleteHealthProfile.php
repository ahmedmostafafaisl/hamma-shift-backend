<?php

declare(strict_types=1);

namespace App\Modules\HealthProfile\Actions;

use App\Modules\HealthProfile\Services\HealthDataDeleter;
use App\Modules\Identity\Models\User;
use App\Shared\Health\HealthAccessLogger;

/** DELETE /me/health-profile: removes every field, including birth year and sex. */
final readonly class DeleteHealthProfile
{
    public function __construct(private HealthDataDeleter $deleter) {}

    public function execute(User $user): void
    {
        $this->deleter->deleteProfile($user->id, HealthAccessLogger::ACTOR_USER, $user->id, 'DELETE /me/health-profile');
    }
}
