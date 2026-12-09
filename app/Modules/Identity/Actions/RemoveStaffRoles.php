<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\StaffAudit;
use App\Modules\Identity\Services\StaffRules;
use Illuminate\Support\Facades\DB;

/** DELETE /admin/staff/{id}/roles: back to a normal app user; dashboard sessions end. */
final readonly class RemoveStaffRoles
{
    public function __construct(
        private StaffRules $rules,
        private StaffAudit $audit,
    ) {}

    public function execute(User $actor, User $staff): void
    {
        $roles = array_values(array_intersect($staff->getRoleNames()->all(), User::STAFF_ROLES));

        $this->rules->ensureNotSelf($actor, $staff);
        $this->rules->ensureMayTouch($actor, $staff, $roles);

        DB::transaction(function () use ($actor, $staff, $roles): void {
            $this->rules->ensureNotLastSuperAdmin($staff);

            $staff->syncRoles(['user']);
            $staff->rotateSecurityStamp();
            $this->audit->record($actor, $staff, 'staff.roles_removed', ['roles' => $roles]);
        });
    }
}
