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
        Schema::create('services', function (Blueprint $table) {
            $table->id();
            $table->foreignId('environment_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('slug');
            $table->string('kind', 30)->default('service');
            $table->string('status', 20)->default('unknown');
            $table->timestampTz('status_since')->nullable();
            $table->timestampTz('last_seen_at')->nullable();
            $table->unsignedInteger('expected_every_seconds')->nullable();
            $table->string('release')->nullable();
            $table->jsonb('health')->nullable();
            $table->timestampTz('quiet_until')->nullable();
            $table->timestampsTz();
            $table->unique(['environment_id', 'slug']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('services');
    }
};
