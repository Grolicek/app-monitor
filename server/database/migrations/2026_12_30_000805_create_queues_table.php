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
        Schema::create('queues', function (Blueprint $table) {
            $table->id();
            $table->foreignId('environment_id')->constrained()->cascadeOnDelete();
            $table->string('connection');
            $table->string('name');
            $table->unsignedInteger('waiting')->default(0);
            $table->unsignedInteger('delayed')->default(0);
            $table->unsignedInteger('reserved')->default(0);
            $table->unsignedInteger('oldest_due_seconds')->default(0);
            $table->timestampTz('measured_at')->nullable();
            $table->timestampTz('last_heartbeat_at')->nullable();
            $table->timestampsTz();
            $table->unique(['environment_id', 'connection', 'name']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('queues');
    }
};
