<?php

declare(strict_types=1);

namespace App\Modules\Identity\Queries;

use Illuminate\Database\Eloquent\Collection;
use Spatie\Permission\Models\Role;

/** Roles of the web guard with their permissions. super_admin is listed but cannot be edited. */
final class RoleQuery
{
    /** @return Collection<int, Role> */
    public function all(): Collection
    {
        return Role::query()->where('guard_name', 'web')->with('permissions')->orderBy('id')->get();
    }

    /** An editable role; super_admin (all permissions implicitly) is a 404. */
    public function editable(string $name): Role
    {
        return Role::query()
            ->where('guard_name', 'web')
            ->where('name', $name)
            ->where('name', '!=', 'super_admin')
            ->firstOrFail();
    }
}
