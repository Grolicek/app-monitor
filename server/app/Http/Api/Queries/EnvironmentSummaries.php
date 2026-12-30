<?php

declare(strict_types=1);

namespace App\Http\Api\Queries;

use App\Core\Enums\EventType;
use App\Core\Enums\ProblemState;
use App\Core\Enums\ServiceStatus;
use App\Core\Enums\Severity;
use App\Core\Metrics\Histogram;
use App\Http\Api\Resources\PlaceResource;
use App\Http\Api\Support\Format;
use App\Models\Environment;
use App\Models\Service;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Builds the summary of many environments with a fixed number of queries.
 */
final class EnvironmentSummaries
{
    private const int ACTIVITY_HOURS = 24;

    private const int RATE_MINUTES = 60;

    /**
     * @param  Collection<int, Environment>  $environments  Each with its project loaded.
     * @return list<array<string, mixed>>
     */
    public function for(Collection $environments): array
    {
        $ids = $environments->pluck('id')->all();
        $services = $this->services($ids);
        $problems = $this->problems($ids);
        $activity = $this->activity($ids);
        $requests = $this->requests($ids);

        return array_values($environments->map(fn (Environment $environment): array => $this->summary(
            $environment,
            $services->get($environment->id) ?? new Collection,
            $problems[$environment->id] ?? ['critical' => 0, 'warning' => 0],
            $activity[$environment->id] ?? [],
            $requests[$environment->id] ?? null,
        ))->all());
    }

    /**
     * @param  Collection<int, Service>  $services
     * @param  array{critical: int, warning: int}  $problems
     * @param  array<int, array{count: int, failures: int}>  $activity
     * @param  array{count: int, failures: int, p95: float|null}|null  $requests
     * @return array<string, mixed>
     */
    private function summary(Environment $environment, Collection $services, array $problems, array $activity, ?array $requests): array
    {
        $slots = range(0, self::ACTIVITY_HOURS - 1);
        $hasRequests = $requests !== null && $requests['count'] > 0;

        return [
            ...PlaceResource::of($environment),
            'status' => $this->status($environment, $services, $problems)->value,
            'lastEventAt' => Format::time($environment->last_event_at),
            'release' => $environment->current_release,
            'openProblems' => $problems,
            'services' => array_values($services->map(fn (Service $service): array => [
                'id' => $service->id,
                'name' => $service->name,
                'status' => $service->status->value,
            ])->all()),
            'activity' => array_map(fn (int $slot): int => $activity[$slot]['count'] ?? 0, $slots),
            'failures' => array_map(fn (int $slot): int => $activity[$slot]['failures'] ?? 0, $slots),
            'requestsPerMinute' => $hasRequests ? round($requests['count'] / self::RATE_MINUTES, 2) : null,
            'errorPercent' => $hasRequests ? round(100 * $requests['failures'] / $requests['count'], 2) : null,
            'p95' => $hasRequests ? $requests['p95'] : null,
        ];
    }

    /**
     * @param  Collection<int, Service>  $services
     * @param  array{critical: int, warning: int}  $problems
     */
    private function status(Environment $environment, Collection $services, array $problems): ServiceStatus
    {
        $statuses = $services->pluck('status');
        $hasData = $environment->last_event_at !== null
            || $statuses->contains(fn (ServiceStatus $status): bool => $status !== ServiceStatus::Unknown);

        return match (true) {
            $problems['critical'] > 0, $statuses->contains(ServiceStatus::Critical) => ServiceStatus::Critical,
            $problems['warning'] > 0, $statuses->contains(ServiceStatus::Warning) => ServiceStatus::Warning,
            $statuses->contains(ServiceStatus::Silent) => ServiceStatus::Silent,
            $hasData => ServiceStatus::Ok,
            default => ServiceStatus::Unknown,
        };
    }

    /**
     * @param  list<int>  $ids
     * @return Collection<int, Collection<int, Service>>
     */
    private function services(array $ids): Collection
    {
        return Service::query()
            ->whereIn('environment_id', $ids)
            ->orderBy('name')
            ->get(['id', 'environment_id', 'name', 'status'])
            ->toBase()
            ->groupBy('environment_id');
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, array{critical: int, warning: int}>
     */
    private function problems(array $ids): array
    {
        $rows = DB::table('problems')
            ->whereIn('environment_id', $ids)
            ->whereNot('state', ProblemState::Resolved->value)
            ->whereNull('parent_id')
            ->groupBy('environment_id')
            ->select('environment_id')
            ->selectRaw('count(*) filter (where severity = ?) as critical', [Severity::Critical->value])
            ->selectRaw('count(*) filter (where severity = ?) as warning', [Severity::Warning->value])
            ->get();
        $counts = [];

        foreach ($rows as $row) {
            $counts[(int) $row->environment_id] = ['critical' => (int) $row->critical, 'warning' => (int) $row->warning];
        }

        return $counts;
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, array<int, array{count: int, failures: int}>>
     */
    private function activity(array $ids): array
    {
        $firstHour = CarbonImmutable::now()->startOfHour()->subHours(self::ACTIVITY_HOURS - 1);
        $rows = DB::table('metric_buckets')
            ->whereIn('environment_id', $ids)
            ->where('resolution', 'hour')
            ->whereIn('type', [EventType::Request->value, EventType::JobAttempt->value])
            ->where('group_hash', '')
            ->where('starts_at', '>=', $firstHour)
            ->groupBy('environment_id', 'starts_at')
            ->select('environment_id')
            ->selectRaw('extract(epoch from starts_at)::bigint as started, sum(count) as count, sum(failures) as failures')
            ->get();
        $activity = [];

        foreach ($rows as $row) {
            $slot = intdiv((int) $row->started - $firstHour->getTimestamp(), 3600);
            $activity[(int) $row->environment_id][$slot] = ['count' => (int) $row->count, 'failures' => (int) $row->failures];
        }

        return $activity;
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, array{count: int, failures: int, p95: float|null}>
     */
    private function requests(array $ids): array
    {
        $rows = DB::table('metric_buckets')
            ->whereIn('environment_id', $ids)
            ->where('resolution', 'minute')
            ->where('type', EventType::Request->value)
            ->where('group_hash', '')
            ->where('starts_at', '>=', CarbonImmutable::now()->startOfMinute()->subMinutes(self::RATE_MINUTES))
            ->get(['environment_id', 'count', 'failures', 'histogram'])
            ->groupBy('environment_id');

        return $rows->map(fn (Collection $minutes): array => [
            'count' => (int) $minutes->sum('count'),
            'failures' => (int) $minutes->sum('failures'),
            'p95' => Format::milliseconds(Histogram::percentile(
                Histogram::merge(...$minutes->map(fn (object $row): array => json_decode($row->histogram, true))->all()),
                95,
            )),
        ])->all();
    }
}
