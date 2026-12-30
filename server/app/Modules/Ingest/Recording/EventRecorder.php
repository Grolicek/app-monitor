<?php

declare(strict_types=1);

namespace App\Modules\Ingest\Recording;

use App\Core\Contracts\EventStore;
use App\Core\Data\IncomingEvent;
use App\Core\Enums\EventType;
use App\Models\Environment;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Stores the events of one delivery and updates the tasks and releases they speak about. The start of a task changes
 * only the task, because its end arrives as the event.
 */
final readonly class EventRecorder
{
    private const int DEADLOCK_ATTEMPTS = 3;

    public function __construct(
        private EventStore $store,
        private TaskRunRecorder $taskRuns,
        private ReleaseRecorder $releases,
    ) {}

    /**
     * @param  iterable<IncomingEvent>  $events
     */
    public function record(Environment $environment, iterable $events): int
    {
        $oldestKept = CarbonImmutable::now()->subDays((int) config('monitor.retention.event_days'));
        $kept = [];
        $taskRuns = [];
        $versions = [];

        foreach ($events as $event) {
            if ($event->occurredAt->isBefore($oldestKept)) {
                continue;
            }

            if ($event->type === EventType::ScheduledTask) {
                $taskRuns[] = $event;
            }

            if (! TaskRunRecorder::isStart($event)) {
                $kept[] = $event;
            }

            if ($event->release !== null && ($versions[$event->release] ?? $event->occurredAt) >= $event->occurredAt) {
                $versions[$event->release] = $event->occurredAt;
            }
        }

        if ($kept === [] && $taskRuns === []) {
            return 0;
        }

        $stored = DB::transaction(function () use ($environment, $kept, $taskRuns): int {
            $this->taskRuns->record($environment, $taskRuns);
            $starts = array_filter($taskRuns, TaskRunRecorder::isStart(...));

            return $this->store->append($environment, $kept) + count($starts);
        }, self::DEADLOCK_ATTEMPTS);

        asort($versions);
        $this->releases->notice($environment, $versions);

        return $stored;
    }
}
