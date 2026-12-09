<?php

declare(strict_types=1);

namespace App\Shared\Contracts;

/**
 * A user's own record (devices, emergency contacts, ...). Ownership policies on these models are
 * never bypassed, not even for super_admin: staff never reach personal or health data through the
 * owner's endpoints (ADR-004, ADR-007).
 */
interface OwnedByUser
{
    public function ownerId(): string;
}
