<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ADR-005: durable idempotency in MySQL (never Redis alone), so a retried SOS or diary
 * write can never create a duplicate, even across a Redis outage.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('idempotency_keys', function (Blueprint $table) {
            $table->id();
            $table->string('owner', 80);             // "user:{id}" — who sent it
            $table->string('scope', 64);             // endpoint scope, e.g. "sos", "diary"
            $table->string('key', 64);               // client Idempotency-Key header
            $table->char('request_hash', 64);        // SHA-256 of method, path and canonical body
            $table->unsignedSmallInteger('response_status')->nullable();
            $table->longText('response_body')->nullable();
            $table->string('response_content_type', 100)->nullable();
            $table->timestamp('expires_at')->index();
            $table->timestamps();

            // The database itself rejects a parallel duplicate.
            $table->unique(['owner', 'scope', 'key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('idempotency_keys');
    }
};
