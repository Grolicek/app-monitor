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
        Schema::create('events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('environment_id')->constrained()->cascadeOnDelete();
            $table->string('type', 30);
            $table->string('group_hash', 32);
            $table->text('name');
            $table->string('status', 30)->nullable();
            $table->unsignedSmallInteger('status_code')->nullable();
            $table->unsignedBigInteger('duration_us')->nullable();
            $table->string('trace_id', 64)->nullable();
            $table->string('host')->nullable();
            $table->string('release')->nullable();
            $table->jsonb('payload')->default('{}');
            $table->timestampTz('occurred_at', 6);
            $table->index(['environment_id', 'type', 'id']);
            $table->index(['environment_id', 'group_hash', 'id']);
            $table->index(['environment_id', 'trace_id']);
            $table->index('occurred_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('events');
    }
};
