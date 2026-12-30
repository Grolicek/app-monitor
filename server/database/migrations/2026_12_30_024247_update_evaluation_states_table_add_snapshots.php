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
        Schema::table('evaluation_states', function (Blueprint $table) {
            $table->text('exception_snapshot')->nullable();
            $table->text('failed_job_snapshot')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('evaluation_states', function (Blueprint $table) {
            $table->dropColumn(['exception_snapshot', 'failed_job_snapshot']);
        });
    }
};
