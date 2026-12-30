<?php

declare(strict_types=1);

namespace App\Modules\SelfCheck;

use Illuminate\Support\Facades\DB;
use Throwable;

final class DatabaseProbe
{
    /**
     * How long the database took to answer in milliseconds, or null when it did not answer.
     */
    public function answerTime(): ?float
    {
        $startedAt = hrtime(true);

        try {
            DB::select('select 1');
        } catch (Throwable) {
            return null;
        }

        return round((hrtime(true) - $startedAt) / 1e6, 2);
    }
}
