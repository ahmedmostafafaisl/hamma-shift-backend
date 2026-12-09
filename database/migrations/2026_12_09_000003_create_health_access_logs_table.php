<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** ADR-007: append-only log of access to health data (no foreign keys: it outlives the user). */
    public function up(): void
    {
        Schema::create('health_access_logs', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('actor_type', 10);
            $table->ulid('actor_id')->nullable();
            $table->ulid('subject_user_id');
            $table->string('category', 40);
            $table->string('record_id', 64)->nullable();
            $table->string('action', 20);
            $table->string('reason', 120);
            $table->string('request_id', 64)->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at');

            $table->index(['subject_user_id', 'created_at']);
            $table->index(['actor_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('health_access_logs');
    }
};
