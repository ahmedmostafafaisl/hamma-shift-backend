<?php

declare(strict_types=1);

namespace App\Modules\Identity\Policies;

use App\Modules\Identity\Models\User;

/**
 * ADR-004 permission checks for /admin/staff (registered as the "staff" abilities on User).
 * The rules that bind super_admin too (self, privileged roles, last super admin) are in StaffRules.
 */
final class StaffPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->checkPermissionTo('staff.manage');
    }

    public function create(User $actor): bool
    {
        return $actor->checkPermissionTo('staff.manage');
    }

    public function update(User $actor, User $staff): bool
    {
        return $actor->checkPermissionTo('staff.manage');
    }

    public function resetTwoFactor(User $actor, User $staff): bool
    {
        return $actor->checkPermissionTo('two_factor.reset');
    }
}
