<?php

declare(strict_types=1);

namespace App\Modules\Problems\Detectors;

use App\Core\Contracts\Detector;
use App\Core\Data\ProblemReport;
use App\Core\Enums\EventType;
use App\Core\Enums\ProblemKind;
use App\Core\Enums\Severity;
use App\Models\Environment;
use Carbon\CarbonImmutable;

final readonly class ServerErrorsDetector implements Detector
{
    private const int WINDOW_MINUTES = 10;

    private const int NAMED_ROUTES = 3;

    public function __construct(private RecentMetrics $metrics, private CauseFinder $causes) {}

    public static function key(): string
    {
        return 'server_errors';
    }

    public function detect(Environment $environment): iterable
    {
        $all = [RecentMetrics::ALL_GROUPS];
        $requests = $this->metrics->sums($environment, EventType::Request, 'count', $all, self::WINDOW_MINUTES)[''] ?? 0;
        $failures = $this->metrics->sums($environment, EventType::Request, 'failures', $all, self::WINDOW_MINUTES)[''] ?? 0;
        $severity = $this->severity($environment, $requests, $failures);

        if ($severity === null) {
            return;
        }

        $cause = $this->causes->behindServerErrors($environment, self::WINDOW_MINUTES);
        $facts = Facts::of($environment)
            ->text('server_errors', $failures)
            ->text('requests', $requests)
            ->percent('share', $failures / $requests * 100);

        foreach ($this->worstRoutes($environment) as $route => $routeFailures) {
            $facts->text('route', "{$route} ({$routeFailures})");
        }

        yield new ProblemReport(
            kind: ProblemKind::ServerErrors,
            fingerprint: self::key().':requests',
            title: __('problems.title.server_errors'),
            severity: $severity,
            occurredAt: CarbonImmutable::now(),
            release: $environment->current_release,
            occurrences: 0,
            context: ['facts' => $facts->all()],
            explainedBy: $cause->fingerprint,
            awaitsExplanation: $cause->isAwaited,
        );
    }

    private function severity(Environment $environment, int $requests, int $failures): ?Severity
    {
        if ($requests === 0) {
            return null;
        }

        $percent = $failures / $requests * 100;

        foreach ([Severity::Critical, Severity::Warning] as $severity) {
            $isReached = $failures >= $environment->limit("server_error_{$severity->value}_count")
                && $percent >= $environment->limit("server_error_{$severity->value}_percent");

            if ($isReached) {
                return $severity;
            }
        }

        return null;
    }

    /**
     * @return array<string, int>
     */
    private function worstRoutes(Environment $environment): array
    {
        return $this->metrics->buckets($environment, EventType::Request, self::WINDOW_MINUTES)
            ->whereNot('group_hash', RecentMetrics::ALL_GROUPS)
            ->where('failures', '>', 0)
            ->toBase()
            ->selectRaw('max(name) as name, sum(failures) as amount')
            ->groupBy('group_hash')
            ->orderByDesc('amount')
            ->limit(self::NAMED_ROUTES)
            ->pluck('amount', 'name')
            ->map(fn (mixed $amount): int => (int) $amount)
            ->all();
    }
}
