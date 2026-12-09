<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ADR-007 / decision H2: one row per user; every health column is TEXT encrypted with the
        // health key (HealthEncrypted cast), so none of it can be read from a database dump.
        Schema::create('health_profiles', function (Blueprint $table) {
            $table->foreignUlid('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('birth_year')->nullable();
            $table->string('sex', 6)->nullable();
            $table->text('weight_kg')->nullable();
            $table->text('height_cm')->nullable();
            $table->text('conditions')->nullable();
            $table->text('allergies')->nullable();
            $table->text('medications')->nullable();
            $table->text('diet_goal')->nullable();
            $table->text('activity_level')->nullable();
            $table->timestamp('health_updated_at')->nullable();
            $table->timestamps();
        });

        // Decision H6: name and phone encrypted with APP_KEY (personal data of a third party).
        Schema::create('emergency_contacts', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('user_id')->constrained()->cascadeOnDelete();
            $table->text('name');
            $table->text('phone');
            $table->string('relationship', 20);
            $table->unsignedTinyInteger('position');
            $table->timestamps();

            $table->index(['user_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('emergency_contacts');
        Schema::dropIfExists('health_profiles');
    }
};
