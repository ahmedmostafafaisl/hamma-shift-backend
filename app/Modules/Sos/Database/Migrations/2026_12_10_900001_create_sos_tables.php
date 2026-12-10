<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/** docs/api/sos.md §2. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sos_requests', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('user_id')->nullable()->constrained()->nullOnDelete();   // null once detached (S9)
            $table->string('status', 16)->default('open');
            $table->string('kind', 12)->default('other');
            $table->text('note')->nullable();                  // encrypted (APP_KEY)
            $table->geography('location', subtype: 'point', srid: 4326);
            $table->unsignedInteger('accuracy_m')->nullable();
            $table->ulid('city_id')->nullable();
            $table->ulid('zone_id')->nullable();
            $table->boolean('outside_service_area')->default(false);
            $table->text('name')->nullable();                  // snapshot, encrypted (APP_KEY)
            $table->text('phone')->nullable();                 // snapshot, encrypted (APP_KEY)
            $table->string('locale', 5)->default('ar');
            $table->text('medical_snapshot')->nullable();      // health key; only with sos_share
            $table->ulid('acknowledged_by')->nullable();
            $table->timestamp('acknowledged_at')->nullable();
            $table->ulid('closed_by')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index(['user_id', 'created_at']);
        });

        Schema::create('sos_locations', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('sos_id')->constrained('sos_requests')->cascadeOnDelete();
            $table->geography('location', subtype: 'point', srid: 4326);
            $table->unsignedInteger('accuracy_m')->nullable();
            $table->timestamp('recorded_at');

            $table->index(['sos_id', 'recorded_at']);
        });

        Schema::create('sos_notes', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('sos_id')->constrained('sos_requests')->cascadeOnDelete();
            $table->ulid('author_id');
            $table->text('body');                              // encrypted (APP_KEY)
            $table->timestamp('created_at');
        });

        // ADR-008: one row per recipient, channel and event, so nobody is told twice.
        Schema::create('sos_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('sos_id')->constrained('sos_requests')->cascadeOnDelete();
            $table->string('event', 16);         // requested | acknowledged | closed
            $table->string('channel', 8);        // sms | push
            $table->string('recipient_type', 8); // contact | device
            $table->string('recipient_id', 26)->nullable();   // cleared when the SOS is detached (S9)
            $table->string('status', 8)->default('pending');  // pending | sent | failed | skipped
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->string('last_error_code', 64)->nullable();
            $table->timestamps();

            $table->unique(['sos_id', 'event', 'channel', 'recipient_type', 'recipient_id'], 'sos_notifications_recipient_unique');
        });

        // Decision S11.
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Permission::findOrCreate('sos.manage', 'web');
        Role::findByName('health_operator', 'web')->givePermissionTo('sos.manage');
        Role::findByName('admin', 'web')->givePermissionTo('sos.manage');
    }

    public function down(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Permission::query()->where('name', 'sos.manage')->delete();

        Schema::dropIfExists('sos_notifications');
        Schema::dropIfExists('sos_notes');
        Schema::dropIfExists('sos_locations');
        Schema::dropIfExists('sos_requests');
    }
};
