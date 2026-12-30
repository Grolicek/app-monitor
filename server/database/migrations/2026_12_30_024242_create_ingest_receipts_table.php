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
        Schema::create('ingest_receipts', function (Blueprint $table) {
            $table->foreignId('environment_id')->constrained()->cascadeOnDelete();
            $table->string('content_hash', 32);
            $table->timestampTz('received_at')->index();
            $table->primary(['environment_id', 'content_hash']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ingest_receipts');
    }
};
