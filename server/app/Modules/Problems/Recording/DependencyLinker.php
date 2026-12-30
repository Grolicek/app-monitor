<?php

declare(strict_types=1);

namespace App\Modules\Problems\Recording;

use App\Core\Enums\ProblemKind;
use App\Core\Enums\ProblemState;
use App\Core\Enums\Severity;
use App\Models\Problem;
use Illuminate\Support\Facades\DB;

/**
 * Hides problems beneath their known cause, beneath the outage of a service they depend on, and further outage reports
 * of one service beneath the first one. Without a known cause a problem never hides beneath a less severe one.
 */
final class DependencyLinker
{
    public function link(Problem $problem): void
    {
        $problem->parent_id = ($this->findCause($problem) ?? $this->findParent($problem))?->id;
        $problem->save();

        if ($problem->parent_id === null) {
            $this->adoptDependents($problem);

            return;
        }

        foreach ($this->unresolvedChildren($problem) as $child) {
            $this->link($child);
        }
    }

    public function releaseChildren(Problem $resolved): void
    {
        foreach ($this->unresolvedChildren($resolved) as $child) {
            $child->notify_after = now()->addMinutes((int) config('monitor.problems.dependency_hold_minutes'));
            $this->link($child);
        }
    }

    private function findCause(Problem $problem): ?Problem
    {
        if ($problem->explained_by === null) {
            return null;
        }

        $cause = Problem::query()
            ->with('parent')
            ->where('environment_id', $problem->environment_id)
            ->where('fingerprint', $problem->explained_by)
            ->whereNot('state', ProblemState::Resolved)
            ->first();

        return $cause === null ? null : $cause->parent ?? $cause;
    }

    private function findParent(Problem $problem): ?Problem
    {
        if ($problem->service_id === null) {
            return null;
        }

        $requiredServices = $this->reachableServices($problem->service_id, 'service_id', 'depends_on_id');

        if ($problem->kind->isAvailabilityProblem()) {
            $requiredServices[] = $problem->service_id;
        }

        if ($requiredServices === []) {
            return null;
        }

        return Problem::query()
            ->whereIn('service_id', $requiredServices)
            ->whereIn('kind', $this->availabilityKinds())
            ->whereNot('state', ProblemState::Resolved)
            ->whereNull('parent_id')
            ->whereKeyNot($problem->id)
            ->when($problem->severity === Severity::Critical, fn ($query) => $query->where('severity', Severity::Critical))
            ->orderBy('opened_at')
            ->orderBy('id')
            ->first();
    }

    private function adoptDependents(Problem $problem): void
    {
        if ($problem->service_id === null || ! $problem->kind->isAvailabilityProblem()) {
            return;
        }

        $dependentServices = $this->reachableServices($problem->service_id, 'depends_on_id', 'service_id');

        if ($dependentServices === []) {
            return;
        }

        $adopted = Problem::query()
            ->whereIn('service_id', $dependentServices)
            ->whereNot('state', ProblemState::Resolved)
            ->whereNull('parent_id')
            ->whereKeyNot($problem->id)
            ->when($problem->severity === Severity::Warning, fn ($query) => $query->where('severity', Severity::Warning))
            ->pluck('id');

        Problem::query()->whereIn('id', $adopted)->update(['parent_id' => $problem->id]);
        Problem::query()->whereIn('parent_id', $adopted)->update(['parent_id' => $problem->id]);
    }

    /**
     * @return list<int>
     */
    private function reachableServices(int $serviceId, string $from, string $to): array
    {
        $rows = DB::select(
            "with recursive reachable(id) as (
                select {$to} from service_dependencies where {$from} = ?
                union
                select dependency.{$to} from service_dependencies dependency
                join reachable on dependency.{$from} = reachable.id
            ) select id from reachable where id <> ?",
            [$serviceId, $serviceId],
        );

        return array_map(fn (object $row): int => (int) $row->id, $rows);
    }

    /**
     * @return iterable<Problem>
     */
    private function unresolvedChildren(Problem $problem): iterable
    {
        return Problem::query()
            ->where('parent_id', $problem->id)
            ->whereNot('state', ProblemState::Resolved)
            ->orderBy('id')
            ->get();
    }

    /**
     * @return list<ProblemKind>
     */
    private function availabilityKinds(): array
    {
        return array_values(array_filter(
            ProblemKind::cases(),
            fn (ProblemKind $kind): bool => $kind->isAvailabilityProblem(),
        ));
    }
}
