<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('update_runs', function (Blueprint $table) {
            $table->id();
            $table->string('from_version', 64);
            $table->string('to_version', 64)->index();
            $table->string('status', 20);
            $table->string('step', 20)->nullable();
            $table->string('trigger', 20);
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('requested_by_name')->nullable();
            $table->text('message')->nullable();
            $table->string('backup_name')->nullable();
            $table->bigInteger('backup_bytes')->nullable();
            $table->boolean('is_abandoned')->default(false);
            $table->timestampTz('reported_at');
            $table->timestampTz('started_at')->nullable();
            $table->timestampTz('finished_at')->nullable();
            $table->timestampsTz();
        });

        DB::statement("create unique index update_runs_one_open on update_runs ((true)) where status in ('waiting', 'running')");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('update_runs');
    }
};
