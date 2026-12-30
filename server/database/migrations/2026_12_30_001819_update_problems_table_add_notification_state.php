<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('problems', function (Blueprint $table) {
            $table->unsignedInteger('episode')->default(1);
            $table->boolean('stays_muted')->default(false);
            $table->timestampTz('alerted_at')->nullable();
            $table->timestampTz('notify_after')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('problems', function (Blueprint $table) {
            $table->dropColumn(['episode', 'stays_muted', 'alerted_at', 'notify_after']);
        });
    }
};
