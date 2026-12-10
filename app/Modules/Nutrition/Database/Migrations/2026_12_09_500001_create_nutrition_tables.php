<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('menu_sections', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('outlet_id')->constrained()->cascadeOnDelete();
            $table->json('name');
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();

            $table->index(['outlet_id', 'position']);
        });

        Schema::create('menu_items', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('outlet_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('section_id')->nullable()->constrained('menu_sections')->nullOnDelete();
            $table->json('name');
            $table->json('description')->nullable();
            $table->string('name_ar', 150)->storedAs("json_unquote(json_extract(`name`, '$.ar'))");
            $table->string('name_en', 150)->storedAs("json_unquote(json_extract(`name`, '$.en'))");
            $table->text('search_ar')->nullable();
            $table->text('search_en')->nullable();
            $table->string('external_ref', 64)->nullable();
            $table->boolean('is_available')->default(true);
            $table->unsignedSmallInteger('position')->default(0);
            $table->ulid('current_nutrition_id')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['outlet_id', 'external_ref']);
            $table->index(['outlet_id', 'section_id', 'position']);
            $table->fullText(['search_ar', 'search_en']);
        });

        Schema::create('products', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->char('gtin', 14)->unique();   // GTIN-14 with leading zeros
            $table->json('name');
            $table->json('brand')->nullable();
            $table->boolean('is_active')->default(true);
            $table->ulid('current_nutrition_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        // ADR-002 provenance; append-only history of every set of values (the plan's verification_logs).
        Schema::create('nutrition_submissions', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulidMorphs('subject');
            $table->string('basis', 12);
            $table->decimal('serving_size', 8, 2)->nullable();
            $table->string('serving_unit', 8)->nullable();
            $table->json('serving_label')->nullable();
            $table->decimal('energy_kcal', 8, 2);
            $table->decimal('protein_g', 8, 2)->nullable();
            $table->decimal('carbohydrate_g', 8, 2)->nullable();
            $table->decimal('sugars_g', 8, 2)->nullable();
            $table->decimal('fat_g', 8, 2)->nullable();
            $table->decimal('saturated_fat_g', 8, 2)->nullable();
            $table->decimal('fibre_g', 8, 2)->nullable();
            $table->decimal('sodium_mg', 8, 2)->nullable();
            $table->json('allergens');
            $table->json('may_contain');
            $table->string('source', 20);
            $table->string('evidence_note', 500)->nullable();
            $table->string('override_reason', 500)->nullable();
            $table->string('status', 12)->default('pending');
            $table->ulid('submitted_by')->nullable();
            $table->string('submitted_via', 12);
            $table->ulid('reviewed_by')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('rejection_reason', 500)->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });

        Schema::create('nutrition_imports', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('outlet_id')->constrained()->cascadeOnDelete();
            $table->ulid('uploaded_by');
            $table->string('file_name', 255);
            $table->string('file_path', 255)->nullable();   // cleared when the file is deleted after 30 days
            $table->string('status', 12)->default('queued');
            $table->boolean('dry_run')->default(false);
            $table->unsignedInteger('rows')->default(0);
            $table->unsignedInteger('created')->default(0);
            $table->unsignedInteger('updated')->default(0);
            $table->unsignedInteger('failed')->default(0);
            $table->json('errors')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nutrition_imports');
        Schema::dropIfExists('nutrition_submissions');
        Schema::dropIfExists('products');
        Schema::dropIfExists('menu_items');
        Schema::dropIfExists('menu_sections');
    }
};
