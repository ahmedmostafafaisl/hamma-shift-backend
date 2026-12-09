<?php

declare(strict_types=1);

namespace App\Modules\Identity\Services;

use App\Modules\Identity\Enums\UserStatus;
use App\Modules\Identity\Exceptions\CannotChangeOwnAccessException;
use App\Modules\Identity\Exceptions\LastSuperAdminException;
use App\Modules\Identity\Exceptions\RoleRequiresSuperAdminException;
use App\Modules\Identity\Models\User;

/**
 * Staff management rules (approved with Step 3.3c). They apply to everyone, super_admin included,
 * so they live here rather than in a policy (Gate::before lets super_admin through policies).
 */
final class StaffRules
{
    public const PRIVILEGED_ROLES = ['admin', 'super_admin'];

    /** Nobody changes their own roles or status. */
    public function ensureNotSelf(User $actor, User $target): void
    {
        if ($actor->is($target)) {
            throw new CannotChangeOwnAccessException;
        }
    }

    /**
     * Only a super_admin grants or removes admin/super_admin, or manages someone who holds them.
     *
     * @param  list<string>  $rolesTouched  roles being granted or removed
     */
    public function ensureMayTouch(User $actor, ?User $target, array $rolesTouched): void
    {
        if ($actor->hasRole('super_admin')) {
            return;
        }

        $privileged = array_intersect($rolesTouched, self::PRIVILEGED_ROLES) !== []
            || ($target !== null && $target->hasAnyRole(self::PRIVILEGED_ROLES));

        if ($privileged) {
            throw new RoleRequiresSuperAdminException;
        }
    }

    /**
     * The last active super_admin is never disabled or demoted. Call inside the transaction
     * that makes the change: the super admins are locked so two demotions cannot race.
     */
    public function ensureNotLastSuperAdmin(User $target): void
    {
        if (! $target->hasRole('super_admin') || $target->status !== UserStatus::Active) {
            return;
        }

        $others = User::query()
            ->role('super_admin')
            ->where('status', UserStatus::Active)
            ->lockForUpdate()
            ->pluck('id')
            ->reject(fn (string $id): bool => $id === $target->id)
            ->count();

        if ($others === 0) {
            throw new LastSuperAdminException;
        }
    }
}
