<?php

declare(strict_types=1);

namespace App\Shared\Contracts;

use App\Shared\Nutrition\EnergyProfile;

/**
 * The diary (M7) reads the owner's profile through this contract and never touches health columns
 * itself. Implemented by the Health profile module. The owner reading their own data is not
 * access-logged (ADR-007).
 */
interface EnergyProfileProvider
{
    public function forUser(string $userId): EnergyProfile;
}
