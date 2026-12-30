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
        Schema::create('metric_buckets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('environment_id')->constrained()->cascadeOnDelete();
            $table->string('type', 30);
            $table->string('group_hash', 32);
            $table->text('name');
            $table->string('resolution', 6);
            $table->timestampTz('starts_at');
            $table->unsignedInteger('count')->default(0);
            $table->unsignedInteger('failures')->default(0);
            $table->unsignedBigInteger('duration_sum_us')->default(0);
            $table->jsonb('histogram')->default('{}');
            $table->unique(['environment_id', 'resolution', 'type', 'group_hash', 'starts_at'], 'metric_buckets_identity');
            $table->index(['resolution', 'starts_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('metric_buckets');
    }
};
