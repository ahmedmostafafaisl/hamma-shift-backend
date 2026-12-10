<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/** Decision NT6. */
return new class extends Migration
{
    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Permission::findOrCreate('notifications.send', 'web');
        Permission::findOrCreate('notifications.safety', 'web');

        Role::findByName('content_editor', 'web')->givePermissionTo('notifications.send');
        Role::findByName('admin', 'web')->givePermissionTo(['notifications.send', 'notifications.safety']);
    }

    public function down(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Permission::query()->whereIn('name', ['notifications.send', 'notifications.safety'])->delete();
    }
};
