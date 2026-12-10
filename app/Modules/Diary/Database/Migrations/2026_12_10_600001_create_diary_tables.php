<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** docs/api/diary.md §2. Personal data (ADR-007), owner-only. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('diary_entries', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('user_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 12);
            $table->nullableUlidMorphs('subject');
            $table->ulid('nutrition_submission_id')->nullable();
            $table->json('name');
            $table->string('meal', 12);
            $table->timestamp('consumed_at');
            $table->date('diary_date');   // Asia/Riyadh business day
            $table->decimal('servings', 5, 2)->nullable();
            $table->decimal('amount', 7, 1)->nullable();
            $table->string('amount_unit', 4)->nullable();
            $table->decimal('energy_kcal', 8, 2);
            $table->decimal('protein_g', 8, 2)->nullable();
            $table->decimal('carbohydrate_g', 8, 2)->nullable();
            $table->decimal('sugars_g', 8, 2)->nullable();
            $table->decimal('fat_g', 8, 2)->nullable();
            $table->decimal('saturated_fat_g', 8, 2)->nullable();
            $table->decimal('fibre_g', 8, 2)->nullable();
            $table->decimal('sodium_mg', 8, 2)->nullable();
            $table->json('allergens');
            $table->string('source', 20);
            $table->timestamps();

            $table->index(['user_id', 'diary_date']);
            $table->index(['user_id', 'consumed_at', 'id']);
        });

        Schema::create('water_entries', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('amount_ml');
            $table->timestamp('consumed_at');
            $table->date('diary_date');
            $table->timestamps();

            $table->index(['user_id', 'diary_date']);
        });

        Schema::create('diary_settings', function (Blueprint $table) {
            $table->foreignUlid('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('calorie_target')->nullable();
            $table->unsignedSmallInteger('water_target_ml')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('diary_settings');
        Schema::dropIfExists('water_entries');
        Schema::dropIfExists('diary_entries');
    }
};
