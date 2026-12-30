<?php

declare(strict_types=1);

namespace App\Modules\Problems\Detectors;

use App\Core\Contracts\Detector;
use App\Core\Data\ProblemReport;
use App\Core\Enums\EventType;
use App\Core\Enums\ProblemKind;
use App\Core\Enums\Severity;
use App\Models\Environment;
use App\Models\Event;
use App\Modules\Problems\Evaluation\EventCursor;
use App\Modules\Problems\Evaluation\EventGroup;
use Illuminate\Support\Collection;

final readonly class FailedJobDetector implements Detector
{
    private const string FAILED_FOR_GOOD = 'failed';

    private const int WINDOW_MINUTES = 60;

    private const int MAXIMUM_RELATED = 1000;

    public function __construct(private EventCursor $cursor, private RecentMetrics $metrics) {}

    public static function key(): string
    {
        return 'failed_job';
    }

    public function detect(Environment $environment): iterable
    {
        $groups = $this->cursor->advance($environment, EventCursor::FAILED_JOBS, EventType::JobAttempt, self::FAILED_FOR_GOOD);
        $hashes = array_map(fn (EventGroup $group): string => $group->hash, $groups);
        $recent = $this->metrics->sums($environment, EventType::JobAttempt, 'failures', $hashes, self::WINDOW_MINUTES);
        $exceptions = $this->exceptionsByTrace($environment, $groups);

        yield from EachGroup::report($groups, fn (EventGroup $group): ProblemReport => $this->describe(
            $environment,
            $group,
            $recent[$group->hash] ?? 0,
            $exceptions,
        ));
    }

    /**
     * @param  Collection<string, Collection<int, Event>>  $exceptions
     */
    private function describe(Environment $environment, EventGroup $group, int $count, Collection $exceptions): ProblemReport
    {
        $isCritical = $count >= $environment->limit('job_failures_critical_per_hour');
        $event = $group->latest;

        return new ProblemReport(
            kind: ProblemKind::FailedJob,
            fingerprint: self::key().':'.$group->hash,
            title: __('problems.title.failed_job', ['job' => $event->name]),
            severity: $isCritical ? Severity::Critical : Severity::Warning,
            occurredAt: $event->occurred_at,
            release: $event->release,
            occurrences: $group->count,
            context: [
                ...ExceptionContext::of($event->payload),
                ...ExceptionContext::of($this->causeOf($event, $exceptions)->payload ?? []),
                'facts' => Facts::of($environment)
                    ->text('queue', $event->payload['queue'] ?? null)
                    ->text('attempt', $event->payload['attempt'] ?? null)
                    ->text('host', $event->host)
                    ->text('recent_count', $count > 0 ? $count : null, ['minutes' => self::WINDOW_MINUTES])
                    ->all(),
            ],
        );
    }

    /**
     * One trace can hold several jobs, so the exception has to name the failed one.
     *
     * @param  Collection<string, Collection<int, Event>>  $exceptions
     */
    private function causeOf(Event $attempt, Collection $exceptions): ?Event
    {
        return $exceptions->get((string) $attempt->trace_id)?->first(
            fn (Event $exception): bool => ($exception->payload['originName'] ?? null) === $attempt->name,
        );
    }

    /**
     * @param  list<EventGroup>  $groups
     * @return Collection<string, Collection<int, Event>>
     */
    private function exceptionsByTrace(Environment $environment, array $groups): Collection
    {
        $traceIds = array_values(array_unique(array_filter(
            array_map(fn (EventGroup $group): ?string => $group->latest->trace_id, $groups),
        )));

        if ($traceIds === []) {
            return new Collection;
        }

        return Event::query()
            ->where('environment_id', $environment->id)
            ->whereIn('trace_id', $traceIds)
            ->where('type', EventType::Exception)
            ->orderByDesc('id')
            ->limit(self::MAXIMUM_RELATED)
            ->get()
            ->toBase()
            ->groupBy(fn (Event $exception): string => (string) $exception->trace_id);
    }
}
