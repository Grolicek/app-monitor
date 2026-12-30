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
        Schema::table('problem_issues', function (Blueprint $table) {
            $table->timestampTz('last_commented_at')->nullable();
            $table->timestampTz('synced_at')->nullable();
            $table->index(['issue_connection_id', 'synced_at']);
            $table->index(['issue_connection_id', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('problem_issues', function (Blueprint $table) {
            $table->dropIndex(['issue_connection_id', 'synced_at']);
            $table->dropIndex(['issue_connection_id', 'created_at']);
            $table->dropColumn(['last_commented_at', 'synced_at']);
        });
    }
};
