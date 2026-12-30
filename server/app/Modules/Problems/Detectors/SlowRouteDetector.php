<?php

declare(strict_types=1);

namespace App\Modules\Problems\Detectors;

use App\Core\Contracts\Detector;
use App\Core\Data\ProblemReport;
use App\Core\Enums\EventType;
use App\Core\Enums\ProblemKind;
use App\Core\Enums\Severity;
use App\Core\Metrics\Histogram;
use App\Models\Environment;
use App\Models\MetricBucket;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * A route counts as slow when every third of the window is slow, so a single short peak stays quiet.
 */
final readonly class SlowRouteDetector implements Detector
{
    private const int PARTS = 3;

    private const int PERCENTILE = 95;

    private const int MINIMUM_REQUESTS = 20;

    private const int MAXIMUM_ROUTES = 50;

    private const int MICROSECONDS_PER_MILLISECOND = 1000;

    public function __construct(private RecentMetrics $metrics) {}

    public static function key(): string
    {
        return 'slow_route';
    }

    public function detect(Environment $environment): iterable
    {
        $minutes = (int) $environment->limit('slow_route_minutes');
        $limit = (int) ($environment->limit('slow_route_milliseconds') * self::MICROSECONDS_PER_MILLISECOND);
        $hashes = $this->suspects($environment, $minutes, $limit);

        if ($hashes === []) {
            return;
        }

        $routes = $this->metrics->buckets($environment, EventType::Request, $minutes)
            ->whereIn('group_hash', $hashes)
            ->orderBy('starts_at')
            ->get()
            ->groupBy('group_hash');

        foreach ($routes as $hash => $buckets) {
            if (! $this->isSlowAllTheTime($buckets, $minutes, $limit)) {
                continue;
            }

            $percentile = Histogram::percentile(Histogram::merge(...$buckets->pluck('histogram')->all()), self::PERCENTILE);

            yield new ProblemReport(
                kind: ProblemKind::SlowRoute,
                fingerprint: self::key().':'.$hash,
                title: __('problems.title.slow_route', ['route' => $buckets->last()->name]),
                severity: Severity::Warning,
                occurredAt: CarbonImmutable::now(),
                release: $environment->current_release,
                occurrences: 0,
                context: [
                    'facts' => Facts::of($environment)
                        ->duration('slowest', $percentile / self::MICROSECONDS_PER_MILLISECOND / 1000)
                        ->duration('limit', $limit / self::MICROSECONDS_PER_MILLISECOND / 1000)
                        ->text('requests', (int) $buckets->sum('count'))
                        ->all(),
                ],
            );
        }
    }

    /**
     * The slowest 5 percent of a slow route alone need at least this much time, which rules out most routes in SQL.
     *
     * @return list<string>
     */
    private function suspects(Environment $environment, int $minutes, int $limit): array
    {
        $slowShare = (100 - self::PERCENTILE) / 100;
        $toleratedShare = $slowShare / Histogram::GROWTH;

        return $this->metrics->buckets($environment, EventType::Request, $minutes)
            ->whereNot('group_hash', RecentMetrics::ALL_GROUPS)
            ->toBase()
            ->select('group_hash')
            ->groupBy('group_hash')
            ->havingRaw('sum(count) >= ?', [self::MINIMUM_REQUESTS])
            ->havingRaw('sum(duration_sum_us) >= sum(count) * cast(? as double precision)', [$limit * $toleratedShare])
            ->orderByRaw('sum(duration_sum_us) desc')
            ->limit(self::MAXIMUM_ROUTES)
            ->pluck('group_hash')
            ->values()
            ->all();
    }

    /**
     * @param  Collection<int, MetricBucket>  $buckets
     */
    private function isSlowAllTheTime(Collection $buckets, int $minutes, int $limit): bool
    {
        $partSeconds = max(60, intdiv($minutes * 60, self::PARTS));
        $parts = min(self::PARTS, $minutes);
        $now = CarbonImmutable::now()->getTimestamp();

        $byPart = $buckets->groupBy(
            fn (MetricBucket $bucket): int => min($parts - 1, intdiv(max(0, $now - $bucket->starts_at->getTimestamp()), $partSeconds)),
        );

        return $byPart->count() === $parts && $byPart->every(
            fn (Collection $part): bool => (Histogram::percentile(Histogram::merge(...$part->pluck('histogram')->all()), self::PERCENTILE) ?? 0) > $limit,
        );
    }
}
