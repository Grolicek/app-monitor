<?php

declare(strict_types=1);

namespace App\Modules\Export\Zabbix;

use App\Core\Enums\EventType;
use App\Core\Enums\ProblemState;
use App\Core\Enums\Severity;
use App\Core\Metrics\Histogram;
use App\Models\Environment;
use App\Models\Export;
use App\Models\Queue;
use App\Models\Service;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/** Every method needs one query for all environments of an export. */
final class SummaryQueries
{
    public const int REQUEST_WINDOW_MINUTES = 5;

    /**
     * @return Collection<int, Environment>
     */
    public function environments(Export $export): Collection
    {
        $projectIds = $export->config['projectIds'] ?? [];
        $environmentIds = $export->config['environmentIds'] ?? [];

        return Environment::query()
            ->with('project:id,name')
            ->whereHas('project', fn (Builder $project) => $project->where('workspace_id', $export->workspace_id))
            ->when($projectIds !== [], fn (Builder $query) => $query->whereIn('project_id', $projectIds))
            ->when($environmentIds !== [], fn (Builder $query) => $query->whereIn('id', $environmentIds))
            ->orderBy('id')
            ->get();
    }

    /**
     * @param  list<int>  $environmentIds
     * @return Collection<int, Service>
     */
    public function services(array $environmentIds): Collection
    {
        return Service::query()
            ->whereIn('environment_id', $environmentIds)
            ->orderBy('id')
            ->get(['id', 'environment_id', 'name', 'status', 'last_seen_at', 'release']);
    }

    /**
     * @param  list<int>  $environmentIds
     * @return Collection<int, Queue>
     */
    public function queues(array $environmentIds): Collection
    {
        return Queue::query()
            ->whereIn('environment_id', $environmentIds)
            ->orderBy('id')
            ->get(['id', 'environment_id', 'connection', 'name', 'waiting', 'oldest_due_seconds']);
    }

    /**
     * Open problems of the first level, counted by the given column.
     *
     * @param  'environment_id'|'service_id'  $column
     * @param  list<int>  $environmentIds
     * @return array<int, array{warnings: int, criticals: int}>
     */
    public function openProblems(string $column, array $environmentIds): array
    {
        $rows = DB::table('problems')
            ->whereIn('environment_id', $environmentIds)
            ->whereNot('state', ProblemState::Resolved->value)
            ->whereNull('parent_id')
            ->whereNotNull($column)
            ->groupBy($column)
            ->select("{$column} as id")
            ->selectRaw('count(*) filter (where severity = ?) as warnings', [Severity::Warning->value])
            ->selectRaw('count(*) filter (where severity = ?) as criticals', [Severity::Critical->value])
            ->get();
        $counts = [];

        foreach ($rows as $row) {
            $counts[(int) $row->id] = ['warnings' => (int) $row->warnings, 'criticals' => (int) $row->criticals];
        }

        return $counts;
    }

    /**
     * Failed attempts of the last hour, keyed by environment, connection and queue name.
     *
     * @param  list<int>  $environmentIds
     * @return array<string, int>
     */
    public function queueFailures(array $environmentIds): array
    {
        $rows = DB::table('events')
            ->whereIn('environment_id', $environmentIds)
            ->where('type', EventType::JobAttempt->value)
            ->where('status', 'failed')
            ->where('occurred_at', '>', now()->subHour())
            ->selectRaw("environment_id, payload->>'connection' as connection, payload->>'queue' as queue, count(*) as failures")
            ->groupByRaw('1, 2, 3')
            ->get();
        $failures = [];

        foreach ($rows as $row) {
            $failures[self::queueKey((int) $row->environment_id, (string) $row->connection, (string) $row->queue)] = (int) $row->failures;
        }

        return $failures;
    }

    public static function queueKey(int $environmentId, string $connection, string $name): string
    {
        return json_encode([$environmentId, $connection, $name], JSON_THROW_ON_ERROR);
    }

    /**
     * Totals of the last complete minutes.
     *
     * @param  list<int>  $environmentIds
     * @return array<int, array{count: int, failures: int, p95Microseconds: int|null}>
     */
    public function requests(array $environmentIds): array
    {
        $thisMinute = now()->startOfMinute();
        $rows = DB::table('metric_buckets')
            ->whereIn('environment_id', $environmentIds)
            ->where('resolution', 'minute')
            ->where('type', EventType::Request->value)
            ->where('group_hash', '')
            ->where('starts_at', '>=', $thisMinute->subMinutes(self::REQUEST_WINDOW_MINUTES))
            ->where('starts_at', '<', $thisMinute)
            ->get(['environment_id', 'count', 'failures', 'histogram']);
        $totals = [];

        foreach ($rows->groupBy('environment_id') as $environmentId => $minutes) {
            $histograms = $minutes->map(fn (object $minute): array => json_decode($minute->histogram, true))->all();
            $totals[(int) $environmentId] = [
                'count' => (int) $minutes->sum('count'),
                'failures' => (int) $minutes->sum('failures'),
                'p95Microseconds' => Histogram::percentile(Histogram::merge(...array_values($histograms)), 95),
            ];
        }

        return $totals;
    }
}
