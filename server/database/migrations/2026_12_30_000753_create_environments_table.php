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
        Schema::create('environments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('slug');
            $table->boolean('is_production')->default(false);
            $table->string('token_hash', 64)->unique();
            $table->string('token_hint', 8);
            $table->jsonb('limits')->default('{}');
            $table->timestampTz('quiet_until')->nullable();
            $table->timestampTz('last_event_at')->nullable();
            $table->string('current_release')->nullable();
            $table->timestampsTz();
            $table->unique(['project_id', 'slug']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('environments');
    }
};
