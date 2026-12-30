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
        Schema::create('update_status', function (Blueprint $table) {
            $table->smallInteger('id')->primary();
            $table->timestampTz('seen_at')->nullable();
            $table->string('engine', 20)->nullable();
            $table->string('updater_version', 64)->nullable();
            $table->string('available_version', 64)->nullable();
            $table->string('digest', 80)->nullable();
            $table->text('notes')->nullable();
            $table->timestampTz('published_at')->nullable();
            $table->timestampTz('checked_at')->nullable();
            $table->text('check_error')->nullable();
            $table->timestampTz('asked_check_at')->nullable();
            $table->timestampsTz();
        });

        DB::statement('alter table update_status add constraint update_status_one_row check (id = 1)');
        DB::table('update_status')->insert(['id' => 1]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('update_status');
    }
};
