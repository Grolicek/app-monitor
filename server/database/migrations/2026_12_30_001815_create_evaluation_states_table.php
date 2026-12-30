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
        Schema::create('evaluation_states', function (Blueprint $table) {
            $table->foreignId('environment_id')->primary()->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('exception_event_id')->default(0);
            $table->unsignedBigInteger('failed_job_event_id')->default(0);
            $table->timestampTz('evaluated_at')->nullable();
            $table->timestampTz('resumed_at')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('evaluation_states');
    }
};
