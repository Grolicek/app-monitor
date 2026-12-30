<?php

declare(strict_types=1);

namespace App\Modules\SelfCheck;

use App\Models\Check;
use App\Models\Workspace;
use Carbon\CarbonImmutable;

/**
 * Finds an active check that should have run a while ago. A check that was just changed or switched on gets its time.
 */
final class LateChecks
{
    private const int LATE_AFTER_SECONDS = 600;

    public function find(Workspace $workspace): ?Finding
    {
        $check = Check::query()
            ->where('is_enabled', true)
            ->whereRelation('environment.project', 'workspace_id', $workspace->id)
            ->whereRaw(
                "greatest(last_run_at, updated_at, created_at) + (interval_seconds + ?) * interval '1 second' < ?",
                [self::LATE_AFTER_SECONDS, CarbonImmutable::now()->toIso8601String()],
            )
            ->orderByRaw('last_run_at asc nulls first')
            ->first();

        return $check === null ? null : new Finding(Finding::CHECKS, $check->last_run_at);
    }
}
