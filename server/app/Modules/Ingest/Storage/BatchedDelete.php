<?php

declare(strict_types=1);

namespace App\Modules\Ingest\Storage;

use Illuminate\Support\Facades\DB;

/**
 * Deletes in small transactions, so retention never holds many locks and never produces one huge write.
 */
final class BatchedDelete
{
    private const int BATCH_SIZE = 5000;

    /**
     * @param  literal-string  $table
     * @param  literal-string  $condition
     * @param  list<mixed>  $bindings
     */
    public static function from(string $table, string $condition, array $bindings, int $batchSize = self::BATCH_SIZE): int
    {
        $deleted = 0;

        do {
            $affected = self::batch($table, $condition, $bindings, $batchSize);
            $deleted += $affected;
        } while ($affected >= $batchSize);

        return $deleted;
    }

    /**
     * Delete until the deadline and tell whether nothing is left.
     *
     * @param  int  $deadline  In nanoseconds of the monotonic clock.
     * @param  literal-string  $table
     * @param  literal-string  $condition
     * @param  list<mixed>  $bindings
     */
    public static function until(int $deadline, string $table, string $condition, array $bindings, int $batchSize = self::BATCH_SIZE): bool
    {
        while (hrtime(true) < $deadline) {
            if (self::batch($table, $condition, $bindings, $batchSize) < $batchSize) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  literal-string  $table
     * @param  literal-string  $condition
     * @param  list<mixed>  $bindings
     */
    private static function batch(string $table, string $condition, array $bindings, int $batchSize): int
    {
        return DB::delete(
            "delete from {$table} where ctid = any(array(select ctid from {$table} where {$condition} limit {$batchSize}))",
            $bindings,
        );
    }
}
