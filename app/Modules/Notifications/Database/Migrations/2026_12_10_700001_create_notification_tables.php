<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** docs/api/notifications.md §2. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('broadcasts', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('category', 16);
            $table->json('title');
            $table->json('body');
            $table->json('link')->nullable();
            $table->json('audience');
            $table->string('status', 12)->default('draft');
            $table->timestamp('scheduled_at')->nullable();
            $table->ulid('created_by');
            $table->timestamp('sent_at')->nullable();
            $table->unsignedInteger('recipients')->default(0);
            $table->unsignedInteger('pushed')->default(0);
            $table->unsignedInteger('push_failed')->default(0);
            $table->timestamps();

            $table->index(['status', 'scheduled_at']);
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('user_id')->constrained()->cascadeOnDelete();
            $table->string('category', 16);
            $table->string('type', 64);
            $table->json('title');
            $table->json('body');
            $table->json('link')->nullable();
            $table->boolean('private')->default(false);
            $table->foreignUlid('broadcast_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('read_at')->nullable();
            $table->string('push_status', 8)->default('none');
            $table->timestamp('created_at')->nullable();

            $table->index(['user_id', 'id']);
            $table->index(['user_id', 'read_at']);
            $table->index('created_at');
            $table->unique(['broadcast_id', 'user_id']);   // a broadcast reaches a user once
        });

        Schema::create('notification_preferences', function (Blueprint $table) {
            $table->foreignUlid('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->boolean('announcements')->default(true);
            $table->boolean('tips')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_preferences');
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('broadcasts');
    }
};
