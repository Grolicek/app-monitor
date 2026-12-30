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
        Schema::create('setup_state', function (Blueprint $table) {
            $table->smallInteger('id')->primary();
            $table->string('code_digest', 64)->nullable();
            $table->jsonb('skipped_steps')->default('[]');
            $table->timestampTz('finished_at')->nullable();
            $table->timestampsTz();
        });

        DB::statement('alter table setup_state add constraint setup_state_one_row check (id = 1)');
        $isAlreadyInUse = DB::table('users')->exists();
        DB::table('setup_state')->insert(['id' => 1, 'finished_at' => $isAlreadyInUse ? now() : null]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('setup_state');
    }
};
