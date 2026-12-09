<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\StaffAudit;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

/** PUT /admin/roles/{name}/permissions: replaces the role's permissions (super_admin has all implicitly). */
final readonly class UpdateRolePermissions
{
    public function __construct(private StaffAudit $audit) {}

    /** @param  list<string>  $permissions */
    public function execute(User $actor, Role $role, array $permissions): Role
    {
        return DB::transaction(function () use ($actor, $role, $permissions): Role {
            $before = $role->permissions->pluck('name')->all();
            $role->syncPermissions($permissions);

            $this->audit->record($actor, $role, 'role.permissions_updated', [
                'role' => $role->name,
                'added' => array_values(array_diff($permissions, $before)),
                'removed' => array_values(array_diff($before, $permissions)),
            ]);

            return $role->load('permissions');
        });
    }
}
