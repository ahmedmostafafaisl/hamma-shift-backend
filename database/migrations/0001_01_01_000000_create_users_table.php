<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Identity (ADR-002, ADR-003): ULID users with a phone, an email, or both.
 * Owned by the Identity module (App\Modules\Identity\Models\User); kept at the start of the
 * framework migrations because sessions and package tables reference it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('name', 120)->nullable();
            $table->string('phone', 20)->nullable()->unique();          // E.164
            $table->timestamp('phone_verified_at')->nullable();
            $table->string('email', 191)->nullable()->unique();         // stored lower-case
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password')->nullable();                     // Argon2id; only with an email
            $table->string('preferred_locale', 2)->default('ar');
            $table->string('status', 24)->default('active');            // active | pending_verification | disabled
            $table->ulid('security_stamp');                              // rotated to end every session
            $table->char('previous_phone_hash', 64)->nullable();         // recycled-phone rule (ADR-003)
            $table->timestamp('last_active_at')->nullable();
            $table->text('two_factor_secret')->nullable();               // encrypted, staff only (3.3b)
            $table->text('two_factor_recovery_codes')->nullable();       // encrypted
            $table->timestamp('two_factor_confirmed_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });

        // A user always has a phone or an email, unless the account is disabled.
        DB::statement(
            "ALTER TABLE users ADD CONSTRAINT users_contact_present
             CHECK (phone IS NOT NULL OR email IS NOT NULL OR status = 'disabled')"
        );

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignUlid('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('users');
    }
};
