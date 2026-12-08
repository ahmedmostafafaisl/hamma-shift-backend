<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ADR-008 transactional outbox: a critical event (e.g. SosRequested) is written in the same
 * transaction as the data that caused it, then delivered to the queue after commit (fast path)
 * or by the outbox:relay command (safety net). Consumers record each message they processed,
 * so a re-delivered message never runs twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('outbox_messages', function (Blueprint $table) {
            $table->id();
            $table->string('type', 100);                 // e.g. "sos.requested"
            $table->string('aggregate_type', 64);        // e.g. "sos_request"
            $table->string('aggregate_id', 64);          // ULID of the record
            $table->json('payload');                     // IDs only, never personal or health data
            $table->string('status', 16)->default('pending');   // pending | dispatched
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('available_at');           // relay picks it up from this time
            $table->timestamp('dispatched_at')->nullable();
            $table->string('last_error', 500)->nullable();
            $table->timestamps();

            $table->index(['status', 'available_at']);
            $table->index(['aggregate_type', 'aggregate_id']);
        });

        Schema::create('outbox_consumptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('outbox_message_id')->constrained('outbox_messages')->cascadeOnDelete();
            $table->string('consumer', 191);             // job class that processed it
            $table->timestamp('created_at');

            $table->unique(['outbox_message_id', 'consumer']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('outbox_consumptions');
        Schema::dropIfExists('outbox_messages');
    }
};
