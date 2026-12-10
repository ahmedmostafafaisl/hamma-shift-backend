<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** docs/api/activity.md §2. Personal data (ADR-007), owner-only. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activity_days', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('user_id')->constrained()->cascadeOnDelete();
            $table->date('date');   // the phone's calendar day (A4)
            $table->string('source', 16);
            $table->unsignedInteger('steps');
            $table->unsignedInteger('distance_m')->nullable();
            $table->unsignedSmallInteger('active_kcal')->nullable();
            $table->unsignedSmallInteger('active_minutes')->nullable();
            $table->timestamp('synced_at');
            $table->timestamps();

            $table->unique(['user_id', 'date', 'source']);
        });

        Schema::create('activity_settings', function (Blueprint $table) {
            $table->foreignUlid('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->unsignedInteger('step_target')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_settings');
        Schema::dropIfExists('activity_days');
    }
};
