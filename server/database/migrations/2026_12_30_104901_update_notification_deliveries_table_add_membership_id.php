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
        Schema::table('notification_deliveries', function (Blueprint $table) {
            $table->foreignId('membership_id')->nullable()->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('channel_id')->nullable()->change();
            $table->index('membership_id');
        });

        DB::statement('alter table notification_deliveries add constraint notification_deliveries_one_receiver check (num_nonnulls(channel_id, membership_id) = 1)');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('notification_deliveries')->whereNotNull('membership_id')->delete();

        Schema::table('notification_deliveries', function (Blueprint $table) {
            $table->dropColumn('membership_id');
            $table->unsignedBigInteger('channel_id')->nullable(false)->change();
        });
    }
};
