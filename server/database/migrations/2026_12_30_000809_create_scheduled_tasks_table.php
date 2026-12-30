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
        Schema::create('scheduled_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('environment_id')->constrained()->cascadeOnDelete();
            $table->string('group_hash', 32);
            $table->text('name');
            $table->string('cron');
            $table->string('timezone')->default('UTC');
            $table->unsignedInteger('repeat_seconds')->default(0);
            $table->string('last_status', 20)->nullable();
            $table->timestampTz('last_run_at')->nullable();
            $table->unsignedBigInteger('last_duration_us')->nullable();
            $table->timestampTz('next_due_at')->nullable();
            $table->unsignedInteger('consecutive_failures')->default(0);
            $table->timestampTz('listed_at')->nullable();
            $table->timestampsTz();
            $table->unique(['environment_id', 'group_hash']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('scheduled_tasks');
    }
};
