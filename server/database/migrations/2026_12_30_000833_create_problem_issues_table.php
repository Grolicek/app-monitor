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
        Schema::create('problem_issues', function (Blueprint $table) {
            $table->id();
            $table->foreignId('problem_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('issue_connection_id')->constrained()->cascadeOnDelete();
            $table->string('external_id');
            $table->text('url');
            $table->boolean('is_open')->default(true);
            $table->unsignedInteger('reported_occurrences')->default(0);
            $table->timestampsTz();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('problem_issues');
    }
};
