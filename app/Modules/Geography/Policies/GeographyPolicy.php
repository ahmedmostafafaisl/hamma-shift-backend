<?php

declare(strict_types=1);

namespace App\Modules\Geography\Policies;

use App\Modules\Identity\Models\User;

/**
 * Dashboard management of cities, zones and points of interest (decision G10). Public reads need
 * no policy: guests may read active geography (A-05).
 */
final class GeographyPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->checkPermissionTo('geography.manage');
    }

    public function view(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function delete(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function restore(User $user): bool
    {
        return $this->viewAny($user);
    }
}
