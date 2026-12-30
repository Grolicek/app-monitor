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
        Schema::create('audit_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('actor_name')->nullable();
            $table->string('action', 60);
            $table->string('subject_type', 40)->nullable();
            $table->string('subject_id', 60)->nullable();
            $table->string('subject_name')->nullable();
            $table->foreignId('person_id')->nullable()->constrained('users')->nullOnDelete();
            $table->jsonb('changes');
            $table->string('ip', 45)->nullable();
            $table->timestampTz('created_at')->index();
            $table->index(['workspace_id', 'id']);
            $table->index('actor_id');
            $table->index('person_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('audit_entries');
    }
};
