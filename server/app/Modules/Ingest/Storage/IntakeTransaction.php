<?php

declare(strict_types=1);

namespace App\Modules\Ingest\Storage;

use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Stores one delivery completely or not at all. The database ends a transaction whose server disappeared.
 */
final class IntakeTransaction
{
    private const int DEADLOCK_ATTEMPTS = 3;

    /**
     * @template Result
     *
     * @param  Closure(): Result  $store
     * @return Result
     */
    public function run(Closure $store): mixed
    {
        return DB::transaction(function () use ($store): mixed {
            DB::statement("set local idle_in_transaction_session_timeout = '60s'");

            return $store();
        }, self::DEADLOCK_ATTEMPTS);
    }
}
