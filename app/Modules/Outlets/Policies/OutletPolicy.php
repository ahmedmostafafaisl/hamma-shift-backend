<?php

declare(strict_types=1);

namespace App\Modules\Outlets\Policies;

use App\Modules\Identity\Models\User;

/**
 * Decision O5: outlets.manage for outlets, branches, hours and photos; outlets.badges for badges.
 * Registered for Outlet, Branch and BranchHourException. Public reads need no policy (guests).
 */
final class OutletPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->checkPermissionTo('outlets.manage');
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

    public function badge(User $user): bool
    {
        return $user->checkPermissionTo('outlets.badges');
    }
}
