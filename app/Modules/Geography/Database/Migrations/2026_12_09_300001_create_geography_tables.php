<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** ADR-002: SRID 4326 spatial columns; spatial indexes need NOT NULL columns. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cities', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('slug', 60)->unique();
            $table->char('country_code', 2)->default('SA');
            $table->json('name');
            $table->geography('center', subtype: 'point', srid: 4326);
            $table->geography('boundary', subtype: 'polygon', srid: 4326)->nullable();
            $table->string('timezone', 40)->default('Asia/Riyadh');
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('zones', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('city_id')->constrained()->restrictOnDelete();
            $table->string('type', 20);
            $table->json('name');
            $table->json('description')->nullable();
            $table->geography('area', subtype: 'multipolygon', srid: 4326);
            $table->unsignedBigInteger('area_m2')->default(0);
            $table->char('color', 7)->default('#2E7D32');
            $table->boolean('is_geofence')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
            $table->softDeletes();

            $table->spatialIndex('area');
            $table->index(['city_id', 'is_active', 'position']);
        });

        Schema::create('points_of_interest', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('city_id')->constrained()->restrictOnDelete();
            $table->string('type', 20);
            $table->json('name');
            $table->json('description')->nullable();
            $table->geography('location', subtype: 'point', srid: 4326);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->spatialIndex('location');
            $table->index(['city_id', 'type', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('points_of_interest');
        Schema::dropIfExists('zones');
        Schema::dropIfExists('cities');
    }
};
