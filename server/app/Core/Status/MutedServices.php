<?php

declare(strict_types=1);

namespace App\Core\Status;

use App\Core\Enums\ProblemKind;
use App\Core\Enums\ProblemState;
use Illuminate\Support\Facades\DB;

/**
 * Finds the services whose silence or health report is muted, directly or through the outage that caused it.
 */
final class MutedServices
{
    /**
     * @param  list<int>  $environmentIds
     * @return list<int>
     */
    public function ids(array $environmentIds): array
    {
        return array_values(DB::table('problems')
            ->leftJoin('problems as parents', 'parents.id', '=', 'problems.parent_id')
            ->whereIn('problems.environment_id', $environmentIds)
            ->whereNotNull('problems.service_id')
            ->whereIn('problems.kind', [ProblemKind::Silence->value, ProblemKind::Health->value])
            ->whereNot('problems.state', ProblemState::Resolved->value)
            ->groupBy('problems.service_id')
            ->havingRaw('bool_and(problems.state = ? or coalesce(parents.state = ?, false))', [
                ProblemState::Muted->value,
                ProblemState::Muted->value,
            ])
            ->pluck('problems.service_id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all());
    }
}
