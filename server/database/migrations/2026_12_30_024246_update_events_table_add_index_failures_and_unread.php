<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const string FAILED = "status = 'failed' or status_code >= 500";

    private const array INDEXES = [
        'events_failed_id_index' => '(environment_id, type, id) where '.self::FAILED,
        'events_failed_group_hash_id_index' => '(environment_id, group_hash, id) where '.self::FAILED,
        'events_failed_occurred_at_index' => '(environment_id, type, occurred_at) where '.self::FAILED,
        'events_unread_index' => "(environment_id, type, written_by) where type = 'exception' or (type = 'job_attempt' and status = 'failed')",
    ];

    public $withinTransaction = false;

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        foreach (self::INDEXES as $name => $definition) {
            DB::statement("drop index concurrently if exists {$name}");
            DB::statement("create index concurrently {$name} on events {$definition}");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        foreach (array_keys(self::INDEXES) as $name) {
            DB::statement("drop index concurrently if exists {$name}");
        }
    }
};
