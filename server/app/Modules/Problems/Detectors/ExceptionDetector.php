<?php

declare(strict_types=1);

namespace App\Modules\Problems\Detectors;

use App\Core\Contracts\Detector;
use App\Core\Data\ProblemReport;
use App\Core\Enums\EventType;
use App\Core\Enums\ProblemKind;
use App\Core\Enums\Severity;
use App\Models\Environment;
use App\Modules\Problems\Evaluation\EventCursor;
use App\Modules\Problems\Evaluation\EventGroup;

final readonly class ExceptionDetector implements Detector
{
    public function __construct(private EventCursor $cursor, private RecentMetrics $metrics, private CauseFinder $causes) {}

    public static function key(): string
    {
        return 'exception';
    }

    public function detect(Environment $environment): iterable
    {
        $groups = $this->cursor->advance($environment, EventCursor::EXCEPTIONS, EventType::Exception);
        $minutes = (int) $environment->limit('exception_critical_minutes');
        $hashes = array_map(fn (EventGroup $group): string => $group->hash, $groups);
        $recent = $this->metrics->sums($environment, EventType::Exception, 'count', $hashes, $minutes);

        $causes = $this->causes->behindExceptions($environment, $hashes);

        yield from EachGroup::report($groups, fn (EventGroup $group): ProblemReport => $this->describe(
            $environment,
            $group,
            $recent[$group->hash] ?? 0,
            $minutes,
            $causes[$group->hash] ?? new Explanation,
        ));
    }

    private function describe(Environment $environment, EventGroup $group, int $count, int $minutes, Explanation $cause): ProblemReport
    {
        $isCritical = $count >= $environment->limit('exception_critical_count');
        $event = $group->latest;

        return new ProblemReport(
            kind: ProblemKind::Exception,
            fingerprint: self::key().':'.$group->hash,
            title: $event->name,
            severity: $isCritical ? Severity::Critical : Severity::Warning,
            occurredAt: $event->occurred_at,
            release: $event->release,
            occurrences: $group->count,
            context: [
                ...ExceptionContext::of($event->payload),
                'facts' => Facts::of($environment)
                    ->text('happened_in', $event->payload['originName'] ?? null)
                    ->text('host', $event->host)
                    ->text('recent_count', $count > 0 ? $count : null, ['minutes' => $minutes])
                    ->all(),
            ],
            explainedBy: $cause->fingerprint,
            awaitsExplanation: $cause->isAwaited,
        );
    }
}
