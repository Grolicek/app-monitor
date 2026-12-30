<?php

declare(strict_types=1);

namespace App\Modules\Ingest\Storage;

use Illuminate\Support\Facades\DB;

/**
 * Deletes in small transactions, so retention never holds many locks and never produces one huge write.
 */
final class BatchedDelete
{
    /**
     * @param  literal-string  $table
     * @param  literal-string  $condition
     * @param  list<mixed>  $bindings
     */
    public static function from(string $table, string $condition, array $bindings, int $batchSize = 5000): int
    {
        $deleted = 0;

        do {
            $affected = DB::delete(
                "delete from {$table} where ctid = any(array(select ctid from {$table} where {$condition} limit {$batchSize}))",
                $bindings,
            );
            $deleted += $affected;
        } while ($affected >= $batchSize);

        return $deleted;
    }
}
