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
        Schema::create('channels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('type', 30);
            $table->string('name');
            $table->text('config');
            $table->string('minimum_severity', 20)->default('warning');
            $table->jsonb('project_ids')->nullable();
            $table->boolean('is_escalation')->default(false);
            $table->boolean('is_enabled')->default(true);
            $table->timestampTz('last_delivered_at')->nullable();
            $table->text('last_error')->nullable();
            $table->timestampsTz();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('channels');
    }
};
