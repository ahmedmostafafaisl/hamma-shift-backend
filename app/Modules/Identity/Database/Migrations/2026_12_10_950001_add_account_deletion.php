<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** docs/api/account-deletion.md (DL1, DL2, DL5, DL7, DL9). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('deletion_requested_at')->nullable();
            $table->timestamp('deletion_due_at')->nullable()->index();
            $table->string('deletion_cancel_token', 64)->nullable();   // SHA-256 of the token
            $table->timestamp('deletion_cancel_expires_at')->nullable();
        });

        // DL5: consent history outlives the account, keyed by the ULID only.
        Schema::table('consents', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
        });

        // ADR-007 deletion ledger: ID and date only, replayed after a backup restore.
        Schema::create('account_deletions', function (Blueprint $table) {
            $table->ulid('user_id')->primary();
            $table->timestamp('requested_at')->nullable();
            $table->timestamp('erased_at');
        });

        Schema::create('data_exports', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('user_id')->constrained()->cascadeOnDelete();
            $table->string('status', 12)->default('queued');   // queued | ready | failed | expired
            $table->string('file_path', 255)->nullable();
            $table->timestamp('ready_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('data_exports');
        Schema::dropIfExists('account_deletions');

        Schema::table('consents', function (Blueprint $table) {
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['deletion_due_at']);
            $table->dropColumn(['deletion_requested_at', 'deletion_due_at', 'deletion_cancel_token', 'deletion_cancel_expires_at']);
        });
    }
};
