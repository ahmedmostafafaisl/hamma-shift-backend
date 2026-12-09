<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Re-granting a newer policy version replaces the old grant without withdrawing it
     * (a withdrawal deletes data). History keeps both rows.
     */
    public function up(): void
    {
        Schema::table('consents', function (Blueprint $table) {
            $table->timestamp('replaced_at')->nullable()->after('withdrawn_at');
        });
    }

    public function down(): void
    {
        Schema::table('consents', function (Blueprint $table) {
            $table->dropColumn('replaced_at');
        });
    }
};
