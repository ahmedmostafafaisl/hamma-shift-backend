<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('outlets', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('category', 20);
            $table->json('name');
            $table->json('description')->nullable();
            // ADR-002: generated columns for sorting; normalised copies for FULLTEXT search (V2).
            $table->string('name_ar', 150)->storedAs("json_unquote(json_extract(`name`, '$.ar'))");
            $table->string('name_en', 150)->storedAs("json_unquote(json_extract(`name`, '$.en'))");
            $table->text('search_ar')->nullable();
            $table->text('search_en')->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('website', 255)->nullable();
            $table->string('status', 12)->default('draft');
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'name_ar', 'id']);
            $table->index(['status', 'name_en', 'id']);
            $table->fullText(['search_ar', 'search_en']);
        });

        Schema::create('outlet_badges', function (Blueprint $table) {
            $table->foreignUlid('outlet_id')->constrained()->cascadeOnDelete();
            $table->string('badge', 30);
            $table->ulid('granted_by')->nullable();
            $table->timestamp('granted_at');
            $table->string('note', 500)->nullable();

            $table->primary(['outlet_id', 'badge']);
        });

        Schema::create('branches', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('outlet_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('city_id')->constrained()->restrictOnDelete();
            $table->json('name')->nullable();
            $table->json('address');
            $table->geography('location', subtype: 'point', srid: 4326);
            $table->string('phone', 20)->nullable();
            $table->boolean('is_open_24h')->default(false);
            $table->string('status', 20)->default('active');
            $table->timestamps();
            $table->softDeletes();

            $table->spatialIndex('location');
            $table->index(['outlet_id', 'status']);
            $table->index(['city_id', 'status']);
        });

        // Decision O6: weekly hours (split shifts allowed; closing before opening = after midnight).
        Schema::create('branch_hours', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('branch_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('day_of_week');   // 0 = Sunday … 6 = Saturday
            $table->time('opens_at');
            $table->time('closes_at');

            $table->index(['branch_id', 'day_of_week']);
        });

        // Dated exceptions that replace the weekly hours (Ramadan, Hajj, holidays).
        Schema::create('branch_hour_exceptions', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('branch_id')->constrained()->cascadeOnDelete();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->json('label')->nullable();
            $table->boolean('is_closed')->default(false);
            $table->json('hours')->nullable();
            $table->timestamps();

            $table->index(['branch_id', 'starts_on', 'ends_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('branch_hour_exceptions');
        Schema::dropIfExists('branch_hours');
        Schema::dropIfExists('branches');
        Schema::dropIfExists('outlet_badges');
        Schema::dropIfExists('outlets');
    }
};
