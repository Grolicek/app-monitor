<?php

declare(strict_types=1);

namespace App\Http\Api\Queries;

use App\Core\Enums\ProblemState;
use App\Core\Enums\Severity;
use App\Http\Api\Support\Cursor;
use App\Http\Api\Support\LikePattern;
use App\Http\Api\Support\Page;
use App\Models\Problem;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Builder;

final class ProblemsQuery
{
    private const int PAGE_SIZE = 50;

    private const array SUMMARY_COLUMNS = [
        'id', 'environment_id', 'service_id', 'parent_id', 'owner_id', 'kind', 'title', 'severity', 'state', 'occurrences',
        'regressions', 'first_seen_at', 'last_seen_at', 'opened_at',
    ];

    private const array CURSOR = ['/^(critical|warning)$/', '/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$/', '/^\d{1,18}$/'];

    /**
     * @param  array<string, mixed>  $filters
     * @return Page<Problem>
     */
    public function page(Workspace $workspace, User $user, array $filters): Page
    {
        $query = $this->listed($workspace);
        $this->filter($query, $user, $filters);
        $this->continueAfter($query, Cursor::decode($filters['cursor'] ?? null, self::CURSOR));
        $rows = $this->ordered($query)->limit(self::PAGE_SIZE + 1)->get()->all();

        return Page::cut(array_values($rows), self::PAGE_SIZE, fn (Problem $problem): string => Cursor::encode([
            $problem->severity->value,
            $problem->last_seen_at->utc()->format('Y-m-d H:i:s'),
            $problem->id,
        ]));
    }

    /** @return list<Problem> */
    public function mostUrgent(Workspace $workspace, int $limit): array
    {
        $query = $this->listed($workspace)
            ->whereNull('parent_id')
            ->whereNot('state', ProblemState::Resolved)
            ->orderByRaw('state = ?', [ProblemState::Muted->value])
            ->orderBy('severity')
            ->orderByRaw('state = ?', [ProblemState::Acknowledged->value])
            ->orderByDesc('last_seen_at')
            ->orderByDesc('id');

        return array_values($query->limit($limit)->get()->all());
    }

    /** @return array{unresolved: int, critical: int, warning: int, mine: int} */
    public function counts(Workspace $workspace, User $user): array
    {
        $row = $this->ofWorkspace($workspace)
            ->whereNull('parent_id')
            ->whereNot('state', ProblemState::Resolved)
            ->toBase()
            ->selectRaw('count(*) as unresolved')
            ->selectRaw('count(*) filter (where severity = ?) as critical', [Severity::Critical->value])
            ->selectRaw('count(*) filter (where severity = ?) as warning', [Severity::Warning->value])
            ->selectRaw('count(*) filter (where owner_id = ?) as mine', [$user->id])
            ->first();

        return [
            'unresolved' => (int) $row->unresolved,
            'critical' => (int) $row->critical,
            'warning' => (int) $row->warning,
            'mine' => (int) $row->mine,
        ];
    }

    /**
     * @param  list<string>  $columns
     * @return Builder<Problem>
     */
    public function withSummary(array $columns = self::SUMMARY_COLUMNS): Builder
    {
        return Problem::query()
            ->select($columns)
            ->with(['environment.project', 'service:id,name', 'owner:id,name', 'issue'])
            ->withCount('children');
    }

    /** @return Builder<Problem> */
    private function listed(Workspace $workspace): Builder
    {
        return $this->withSummary()->whereRelation('environment.project', 'workspace_id', $workspace->id);
    }

    /** @return Builder<Problem> */
    private function ofWorkspace(Workspace $workspace): Builder
    {
        return Problem::query()->whereRelation('environment.project', 'workspace_id', $workspace->id);
    }

    /**
     * @param  Builder<Problem>  $query
     * @param  array<string, mixed>  $filters
     */
    private function filter(Builder $query, User $user, array $filters): void
    {
        $state = $filters['state'] ?? 'unresolved';

        if ($state === 'unresolved') {
            $query->whereNot('state', ProblemState::Resolved);
        } elseif ($state !== 'all') {
            $query->where('state', $state);
        }

        foreach (['severity', 'kind'] as $column) {
            if (isset($filters[$column])) {
                $query->where($column, $filters[$column]);
            }
        }

        if (isset($filters['environment'])) {
            $query->where('environment_id', $filters['environment']);
        }

        if (isset($filters['project'])) {
            $query->whereRelation('environment.project', 'slug', $filters['project']);
        }

        if (isset($filters['owner'])) {
            $query->where('owner_id', $filters['owner'] === 'me' ? $user->id : (int) $filters['owner']);
        }

        if (isset($filters['search'])) {
            $query->where('title', 'ilike', LikePattern::contains($filters['search']));
        } else {
            $query->whereNull('parent_id');
        }
    }

    /**
     * @param  Builder<Problem>  $query
     * @param  list<string>|null  $position
     */
    private function continueAfter(Builder $query, ?array $position): void
    {
        if ($position === null) {
            return;
        }

        [$severity, $lastSeenAt, $id] = $position;
        $query->whereRaw(
            '(severity > ? or (severity = ? and (last_seen_at, id) < (?::timestamptz, ?::bigint)))',
            [$severity, $severity, $lastSeenAt, $id],
        );
    }

    /**
     * The word critical sorts before the word warning.
     *
     * @param  Builder<Problem>  $query
     * @return Builder<Problem>
     */
    private function ordered(Builder $query): Builder
    {
        return $query->orderBy('severity')->orderByDesc('last_seen_at')->orderByDesc('id');
    }
}
