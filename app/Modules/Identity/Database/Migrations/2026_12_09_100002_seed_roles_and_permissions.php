<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * ADR-004 Phase 1 roles and Identity's permissions. A data migration (not a seeder) so every
 * environment, including tests and production, has exactly the same roles.
 */
return new class extends Migration
{
    private const GUARD = 'web';

    private const ROLES = ['user', 'content_editor', 'nutrition_reviewer', 'health_operator', 'admin', 'super_admin'];

    private const PERMISSIONS = ['users.view', 'users.manage', 'roles.manage', 'staff.manage', 'two_factor.reset'];

    /** super_admin gets everything through Gate::before (Step 3.3b), so it needs no explicit grants. */
    private const GRANTS = [
        'admin' => ['users.view', 'users.manage', 'staff.manage'],
    ];

    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::PERMISSIONS as $name) {
            Permission::findOrCreate($name, self::GUARD);
        }

        foreach (self::ROLES as $name) {
            Role::findOrCreate($name, self::GUARD);
        }

        foreach (self::GRANTS as $role => $permissions) {
            Role::findByName($role, self::GUARD)->givePermissionTo($permissions);
        }
    }

    public function down(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Role::query()->whereIn('name', self::ROLES)->delete();
        Permission::query()->whereIn('name', self::PERMISSIONS)->delete();
    }
};
