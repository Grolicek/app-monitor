<?php

declare(strict_types=1);

namespace App\Modules\Export\Zabbix;

use App\Core\Enums\ServiceStatus;
use App\Models\Environment;
use App\Models\Export;
use App\Models\Queue;
use App\Models\Service;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/** A value without a measurement is left out, so the reader keeps its last value. */
final readonly class SummaryBuilder
{
    private const int FORMAT_VERSION = 1;

    private const array NO_PROBLEMS = ['warnings' => 0, 'criticals' => 0];

    public function __construct(private SummaryQueries $queries) {}

    /**
     * @return array<string, mixed>
     */
    public function build(Export $export): array
    {
        $environments = $this->queries->environments($export)->keyBy('id');
        $ids = array_values($environments->map(fn (Environment $environment): int => $environment->id)->all());
        $services = $this->queries->services($ids);

        return [
            'meta' => ['generatedAt' => now()->getTimestamp(), 'version' => self::FORMAT_VERSION],
            'environments' => $this->environments($export, $environments, $services, $ids),
            'services' => $this->includes($export, 'includeServices') ? $this->services($environments, $services, $ids) : [],
            'queues' => $this->includes($export, 'includeQueues') ? $this->queues($environments, $ids) : [],
        ];
    }

    private function includes(Export $export, string $choice): bool
    {
        return (bool) ($export->config[$choice] ?? true);
    }

    /**
     * @param  Collection<int, Environment>  $environments
     * @param  Collection<int, Service>  $services
     * @param  list<int>  $ids
     * @return list<array<string, mixed>>
     */
    private function environments(Export $export, Collection $environments, Collection $services, array $ids): array
    {
        $problems = $this->queries->openProblems('environment_id', $ids);
        $servicesByEnvironment = $services->groupBy('environment_id');
        $includesRequests = $this->includes($export, 'includeRequests');
        $requests = $includesRequests ? $this->queries->requests($ids) : [];
        $rows = [];

        foreach ($environments as $environment) {
            $openProblems = $problems[$environment->id] ?? self::NO_PROBLEMS;
            $row = [
                'id' => "environment-{$environment->id}",
                'name' => $environment->name,
                'project' => $environment->project->name,
                'isProduction' => $environment->is_production ? 1 : 0,
                'status' => StatusNumber::of($this->status(
                    $environment,
                    $servicesByEnvironment->get($environment->id) ?? new Collection,
                    $openProblems,
                )),
                'openWarnings' => $openProblems['warnings'],
                'openCriticals' => $openProblems['criticals'],
                ...$this->contact($environment->last_event_at),
                'release' => $environment->current_release ?? '',
            ];

            if ($includesRequests) {
                $row = [...$row, ...$this->requestValues($requests[$environment->id] ?? null)];
            }

            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * @param  array{count: int, failures: int, p95Microseconds: int|null}|null  $totals
     * @return array<string, int|float>
     */
    private function requestValues(?array $totals): array
    {
        $values = [
            'requestsPerMinute' => round(($totals['count'] ?? 0) / SummaryQueries::REQUEST_WINDOW_MINUTES, 2),
            'serverErrorsPerMinute' => round(($totals['failures'] ?? 0) / SummaryQueries::REQUEST_WINDOW_MINUTES, 2),
        ];

        if (isset($totals['p95Microseconds'])) {
            $values['p95Milliseconds'] = round($totals['p95Microseconds'] / 1000, 2);
        }

        return $values;
    }

    /**
     * @param  Collection<int, Environment>  $environments
     * @param  Collection<int, Service>  $services
     * @param  list<int>  $ids
     * @return list<array<string, mixed>>
     */
    private function services(Collection $environments, Collection $services, array $ids): array
    {
        $problems = $this->queries->openProblems('service_id', $ids);
        $rows = [];

        foreach ($services as $service) {
            $openProblems = $problems[$service->id] ?? self::NO_PROBLEMS;
            $rows[] = [
                'id' => "service-{$service->id}",
                'name' => $service->name,
                ...$this->place($environments[$service->environment_id]),
                'status' => StatusNumber::of($service->status),
                'openWarnings' => $openProblems['warnings'],
                'openCriticals' => $openProblems['criticals'],
                ...$this->contact($service->last_seen_at),
                'release' => $service->release ?? '',
            ];
        }

        return $rows;
    }

    /**
     * @param  Collection<int, Environment>  $environments
     * @param  list<int>  $ids
     * @return list<array<string, mixed>>
     */
    private function queues(Collection $environments, array $ids): array
    {
        $failures = $this->queries->queueFailures($ids);

        return array_values($this->queries->queues($ids)->toBase()->map(fn (Queue $queue): array => [
            'id' => "queue-{$queue->id}",
            'name' => "{$queue->connection}:{$queue->name}",
            ...$this->place($environments[$queue->environment_id]),
            'waiting' => $queue->waiting,
            'oldestDueSeconds' => $queue->oldest_due_seconds,
            'failuresLastHour' => $failures[SummaryQueries::queueKey($queue->environment_id, $queue->connection, $queue->name)] ?? 0,
        ])->all());
    }

    /**
     * @return array{environment: string, project: string}
     */
    private function place(Environment $environment): array
    {
        return ['environment' => $environment->name, 'project' => $environment->project->name];
    }

    /**
     * @return array{lastContact?: int}
     */
    private function contact(?CarbonImmutable $time): array
    {
        return $time === null ? [] : ['lastContact' => $time->getTimestamp()];
    }

    /**
     * @param  Collection<int, Service>  $services
     * @param  array{warnings: int, criticals: int}  $openProblems
     */
    private function status(Environment $environment, Collection $services, array $openProblems): ServiceStatus
    {
        $statuses = $services->pluck('status');
        $hasData = $environment->last_event_at !== null
            || $statuses->contains(fn (ServiceStatus $status): bool => $status !== ServiceStatus::Unknown);

        return match (true) {
            $openProblems['criticals'] > 0, $statuses->contains(ServiceStatus::Critical) => ServiceStatus::Critical,
            $openProblems['warnings'] > 0, $statuses->contains(ServiceStatus::Warning) => ServiceStatus::Warning,
            $statuses->contains(ServiceStatus::Silent) => ServiceStatus::Silent,
            $hasData => ServiceStatus::Ok,
            default => ServiceStatus::Unknown,
        };
    }
}
