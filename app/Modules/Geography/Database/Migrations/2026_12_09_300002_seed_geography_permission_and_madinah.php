<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Decision G10: geography.manage for admin. Decision G11: only facts that are certain are seeded,
 * the city of Madinah with an approximate centre (the Prophet's Mosque) and no boundary.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Permission::findOrCreate('geography.manage', 'web');
        Role::findByName('admin', 'web')->givePermissionTo('geography.manage');

        if (DB::table('cities')->where('slug', 'madinah')->doesntExist()) {
            DB::table('cities')->insert([
                'id' => (string) Str::ulid(),
                'slug' => 'madinah',
                'country_code' => 'SA',
                'name' => json_encode(['ar' => 'المدينة المنورة', 'en' => 'Madinah'], JSON_UNESCAPED_UNICODE),
                'center' => DB::raw("ST_GeomFromText('POINT(39.6112 24.4672)', 4326, 'axis-order=long-lat')"),
                'timezone' => 'Asia/Riyadh',
                'is_active' => true,
                'position' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('cities')->where('slug', 'madinah')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Permission::query()->where('name', 'geography.manage')->delete();
    }
};
