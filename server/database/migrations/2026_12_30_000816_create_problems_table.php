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
        Schema::create('problems', function (Blueprint $table) {
            $table->id();
            $table->foreignId('environment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('service_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('problems')->nullOnDelete();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('kind', 30);
            $table->string('fingerprint', 64);
            $table->text('title');
            $table->string('severity', 20);
            $table->string('state', 20)->default('open');
            $table->unsignedInteger('occurrences')->default(1);
            $table->unsignedInteger('regressions')->default(0);
            $table->timestampTz('first_seen_at');
            $table->timestampTz('last_seen_at');
            $table->timestampTz('opened_at');
            $table->timestampTz('acknowledged_at')->nullable();
            $table->timestampTz('muted_until')->nullable();
            $table->timestampTz('resolved_at')->nullable();
            $table->timestampTz('escalated_at')->nullable();
            $table->timestampTz('last_notified_at')->nullable();
            $table->string('release')->nullable();
            $table->jsonb('context')->default('{}');
            $table->timestampsTz();
            $table->unique(['environment_id', 'fingerprint']);
            $table->index(['state', 'severity', 'last_seen_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('problems');
    }
};
