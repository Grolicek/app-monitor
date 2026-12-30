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
        Schema::create('checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('environment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('service_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('type', 30);
            $table->string('name');
            $table->jsonb('config')->default('{}');
            $table->unsignedInteger('interval_seconds')->default(60);
            $table->boolean('is_enabled')->default(true);
            $table->string('last_status', 20)->nullable();
            $table->text('last_summary')->nullable();
            $table->unsignedInteger('consecutive_failures')->default(0);
            $table->timestampTz('last_run_at')->nullable();
            $table->timestampsTz();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('checks');
    }
};
