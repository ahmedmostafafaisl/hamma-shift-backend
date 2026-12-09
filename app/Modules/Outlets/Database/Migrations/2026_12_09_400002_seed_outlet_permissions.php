<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/** Decision O5. */
return new class extends Migration
{
    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Permission::findOrCreate('outlets.manage', 'web');
        Permission::findOrCreate('outlets.badges', 'web');

        Role::findByName('admin', 'web')->givePermissionTo(['outlets.manage', 'outlets.badges']);
        Role::findByName('nutrition_reviewer', 'web')->givePermissionTo('outlets.badges');
    }

    public function down(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Permission::query()->whereIn('name', ['outlets.manage', 'outlets.badges'])->delete();
    }
};
