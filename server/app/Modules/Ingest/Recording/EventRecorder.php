<?php

declare(strict_types=1);

namespace App\Modules\Ingest\Recording;

use App\Core\Contracts\EventStore;
use App\Core\Data\IncomingEvent;
use App\Core\Enums\ChangedPart;
use App\Core\Events\EnvironmentChanged;
use App\Models\Environment;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;

/**
 * Stores the events of one delivery and updates the tasks and releases they speak about. The start of a task changes
 * only the task, because its end arrives as the event.
 */
final readonly class EventRecorder
{
    public function __construct(
        private EventStore $store,
        private TaskRunRecorder $taskRuns,
        private ReleaseRecorder $releases,
        private Dispatcher $events,
    ) {}

    /**
     * @param  iterable<IncomingEvent>  $events
     */
    public function record(Environment $environment, iterable $events): int
    {
        return DB::transaction(function () use ($environment, $events): int {
            $passage = new EventPassage($environment, $this->taskRuns);
            $stored = $this->store->append($environment, $passage->finishedEvents($events));
            DB::afterCommit(function () use ($environment, $passage): void {
                rescue(fn () => $this->releases->notice($environment, $passage->versions()));
            });

            if ($stored > 0) {
                $this->events->dispatch(new EnvironmentChanged($environment->id, ChangedPart::Traffic));
            }

            return $stored + $passage->starts();
        });
    }
}
