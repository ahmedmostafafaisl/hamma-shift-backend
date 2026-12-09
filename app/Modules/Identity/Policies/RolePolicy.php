<?php

declare(strict_types=1);

namespace App\Modules\Identity\Policies;

use App\Modules\Identity\Models\User;
use Spatie\Permission\Models\Role;

/** ADR-004: roles and their permissions are managed with "roles.manage" (super_admin only by default). */
final class RolePolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->checkPermissionTo('roles.manage');
    }

    public function update(User $actor, Role $role): bool
    {
        return $actor->checkPermissionTo('roles.manage');
    }
}
