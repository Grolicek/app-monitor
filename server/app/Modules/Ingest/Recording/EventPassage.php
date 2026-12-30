<?php

declare(strict_types=1);

namespace App\Modules\Ingest\Recording;

use App\Core\Data\IncomingEvent;
use App\Core\Enums\EventType;
use App\Models\Environment;
use Carbon\CarbonImmutable;
use Generator;

/**
 * Hands out the events of one delivery one after the other and picks up the task runs and the versions on the way.
 */
final class EventPassage
{
    private const int MAXIMUM_VERSIONS = 100;

    private const int RUNS_PER_PORTION = 1000;

    private int $starts = 0;

    /** @var list<IncomingEvent> */
    private array $runs = [];

    /** @var array<string, CarbonImmutable> */
    private array $versions = [];

    public function __construct(private readonly Environment $environment, private readonly TaskRunRecorder $taskRuns) {}

    /**
     * @param  iterable<IncomingEvent>  $events
     * @return Generator<int, IncomingEvent>
     */
    public function finishedEvents(iterable $events): Generator
    {
        $oldestKept = CarbonImmutable::now()->subDays((int) config('monitor.retention.event_days'));

        foreach ($events as $event) {
            if ($event->occurredAt->isBefore($oldestKept)) {
                continue;
            }

            $this->noteVersion($event);
            $this->noteRun($event);

            if (! TaskRunRecorder::isStart($event)) {
                yield $event;
            }
        }

        $this->recordRuns();
    }

    public function starts(): int
    {
        return $this->starts;
    }

    /**
     * @return array<string, CarbonImmutable> The first moment of each version, oldest first.
     */
    public function versions(): array
    {
        asort($this->versions);

        return $this->versions;
    }

    private function noteVersion(IncomingEvent $event): void
    {
        if ($event->release === null) {
            return;
        }

        $firstSeenAt = $this->versions[$event->release] ?? null;
        $hasSpace = $firstSeenAt !== null || count($this->versions) < self::MAXIMUM_VERSIONS;

        if ($hasSpace && ($firstSeenAt === null || $event->occurredAt->isBefore($firstSeenAt))) {
            $this->versions[$event->release] = $event->occurredAt;
        }
    }

    private function noteRun(IncomingEvent $event): void
    {
        if ($event->type !== EventType::ScheduledTask) {
            return;
        }

        $this->runs[] = $event;
        $this->starts += TaskRunRecorder::isStart($event) ? 1 : 0;

        if (count($this->runs) >= self::RUNS_PER_PORTION) {
            $this->recordRuns();
        }
    }

    private function recordRuns(): void
    {
        $this->taskRuns->record($this->environment, $this->runs);
        $this->runs = [];
    }
}
