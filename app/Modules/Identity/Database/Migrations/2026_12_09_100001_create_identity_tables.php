<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ADR-003: one-time codes, never stored in clear text.
        Schema::create('otp_codes', function (Blueprint $table) {
            $table->id();
            $table->char('destination_hash', 64);
            $table->string('channel', 8);
            $table->string('purpose', 24);
            $table->char('code_hash', 64);
            $table->foreignUlid('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('expires_at');
            $table->timestamp('consumed_at')->nullable();
            $table->timestamp('created_at');

            $table->index(['destination_hash', 'purpose', 'consumed_at']);
            $table->index('expires_at');
        });

        // ADR-003: one row per signed-in phone, tied to its Sanctum token.
        Schema::create('user_devices', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('token_id')->unique()->constrained('personal_access_tokens')->cascadeOnDelete();
            $table->string('device_id', 100);
            $table->string('platform', 10);
            $table->string('name', 100)->nullable();
            $table->string('app_version', 20)->nullable();
            $table->text('push_token')->nullable();       // encrypted
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'device_id']);
        });

        // ADR-007: consent per purpose and policy version.
        Schema::create('consents', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('user_id')->constrained()->cascadeOnDelete();
            $table->string('purpose', 40);
            $table->string('policy_version', 40);
            $table->timestamp('granted_at');
            $table->timestamp('withdrawn_at')->nullable();
            $table->string('channel', 20);
            $table->timestamps();

            $table->index(['user_id', 'purpose']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('consents');
        Schema::dropIfExists('user_devices');
        Schema::dropIfExists('otp_codes');
    }
};
