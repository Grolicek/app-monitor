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
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_administrator')->default(false);
        });

        $oldestOwner = DB::table('users')
            ->join('memberships', 'memberships.user_id', '=', 'users.id')
            ->join('workspaces', 'workspaces.id', '=', 'memberships.workspace_id')
            ->where('memberships.role', 'owner')
            ->whereNull('memberships.invited_at')
            ->whereNull('memberships.blocked_at')
            ->whereNull('users.invited_at')
            ->orderByRaw("coalesce(workspaces.settings->>'isDemo', 'false') = 'true'")
            ->orderBy('users.id')
            ->value('users.id');

        if ($oldestOwner !== null) {
            DB::table('users')->where('id', $oldestOwner)->update(['is_administrator' => true]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('is_administrator');
        });
    }
};
