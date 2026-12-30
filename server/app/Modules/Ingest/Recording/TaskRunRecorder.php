<?php

declare(strict_types=1);

namespace App\Modules\Ingest\Recording;

use App\Core\Data\IncomingEvent;
use App\Core\Enums\EventType;
use App\Models\Environment;
use App\Models\ScheduledTask;
use App\Modules\Ingest\Reading\Fields;
use App\Modules\Ingest\Reading\TaskIdentity;
use App\Modules\Ingest\Storage\GroupHash;
use Carbon\CarbonImmutable;

/**
 * Applies the runs of scheduled tasks to the task list.
 */
final class TaskRunRecorder
{
    private const string STARTED = 'started';

    private const int CLOCK_TOLERANCE_SECONDS = 2;

    private const int TASKS_PER_STATEMENT = 500;

    private const int STATUS_LENGTH = 20;

    public static function isStart(IncomingEvent $event): bool
    {
        return $event->type === EventType::ScheduledTask && $event->status === self::STARTED;
    }

    /**
     * @param  list<IncomingEvent>  $runs
     */
    public function record(Environment $environment, array $runs): void
    {
        if ($runs === []) {
            return;
        }

        usort($runs, static fn (IncomingEvent $a, IncomingEvent $b): int => $a->occurredAt <=> $b->occurredAt);
        $runsByTask = [];

        foreach ($runs as $run) {
            $runsByTask[GroupHash::of($run->groupKey)][] = $run;
        }

        ksort($runsByTask, SORT_STRING);

        foreach (array_chunk($runsByTask, self::TASKS_PER_STATEMENT, true) as $portion) {
            $this->recordPortion($environment, $portion);
        }
    }

    /**
     * @param  array<array-key, list<IncomingEvent>>  $runsByTask
     */
    private function recordPortion(Environment $environment, array $runsByTask): void
    {
        foreach ($this->tasks($environment, $runsByTask) as $task) {
            foreach ($runsByTask[$task->group_hash] as $run) {
                $this->apply($task, $run);
            }

            if ($task->isDirty()) {
                $task->save();
            }
        }
    }

    /**
     * @param  array<array-key, list<IncomingEvent>>  $runsByTask
     * @return iterable<ScheduledTask>
     */
    private function tasks(Environment $environment, array $runsByTask): iterable
    {
        $tasks = $this->locked($environment, array_keys($runsByTask));
        $missing = array_diff_key($runsByTask, $tasks);

        if ($missing === []) {
            return $tasks;
        }

        $free = Ceiling::Tasks->value - $environment->scheduledTasks()->count();
        $rows = [];

        foreach (array_slice($missing, 0, max(0, $free), true) as $groupHash => $runs) {
            $identity = $this->identity($runs[0]);

            if ($identity !== null) {
                $rows[] = [
                    'environment_id' => $environment->id,
                    'group_hash' => (string) $groupHash,
                    'name' => $runs[0]->name,
                    'cron' => $identity->cron,
                    'timezone' => $identity->timezone,
                    'repeat_seconds' => $identity->repeatSeconds,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }
        }

        ScheduledTask::query()->insertOrIgnore($rows);

        return $this->locked($environment, array_keys($runsByTask));
    }

    /**
     * @param  list<array-key>  $groupHashes
     * @return array<string, ScheduledTask>
     */
    private function locked(Environment $environment, array $groupHashes): array
    {
        return $environment->scheduledTasks()
            ->whereIn('group_hash', array_map(strval(...), $groupHashes))
            ->orderBy('group_hash')
            ->lockForUpdate()
            ->get()
            ->keyBy('group_hash')
            ->all();
    }

    private function apply(ScheduledTask $task, IncomingEvent $run): void
    {
        $occurredAt = $run->occurredAt->startOfSecond();

        if ($run->status === 'skipped') {
            $this->skip($task, $run);

            return;
        }

        if ($task->last_run_at !== null && $occurredAt->lessThanOrEqualTo($task->last_run_at)) {
            return;
        }

        if (self::isStart($run)) {
            $this->start($task, $occurredAt);

            return;
        }

        $task->last_run_at = $occurredAt;
        $task->last_status = $this->shortStatus($run);
        $task->last_duration_us = $run->durationMicroseconds;
        $task->consecutive_failures = $run->status === 'failed' ? $task->consecutive_failures + 1 : 0;
        $this->endRun($task, $occurredAt);
        $this->moveDueDate($task, $run);
    }

    /**
     * The oldest unfinished run counts, so a task that starts again and again without an end still shows.
     */
    private function start(ScheduledTask $task, CarbonImmutable $startedAt): void
    {
        $isStartedAgain = $task->last_started_at?->addSeconds($task->longestRunningSeconds())->isAfter($startedAt) ?? false;

        if ($task->running_since === null || ! $isStartedAgain) {
            $task->running_since = $startedAt;
        }

        $task->last_started_at = $startedAt;
    }

    /**
     * A run that started later than the one that ended is still going on.
     */
    private function endRun(ScheduledTask $task, CarbonImmutable $startedAt): void
    {
        $isAnotherRunning = $task->last_started_at?->isAfter($startedAt->addSeconds(self::CLOCK_TOLERANCE_SECONDS)) ?? false;

        $task->running_since = $isAnotherRunning ? $task->last_started_at : null;
    }

    /**
     * Servers that lose the race for a task on one server report a skip after the real run, which says nothing new.
     */
    private function skip(ScheduledTask $task, IncomingEvent $run): void
    {
        if ($task->next_due_at !== null && $run->occurredAt->isBefore($task->next_due_at)) {
            return;
        }

        $task->last_status = $this->shortStatus($run);
        $this->moveDueDate($task, $run);
    }

    private function moveDueDate(ScheduledTask $task, IncomingEvent $run): void
    {
        $nextDueAt = $this->identity($run)?->nextDueAfter($run->occurredAt->startOfSecond());

        if ($nextDueAt !== null && ($task->next_due_at === null || $nextDueAt->isAfter($task->next_due_at))) {
            $task->next_due_at = $nextDueAt;
        }
    }

    private function identity(IncomingEvent $run): ?TaskIdentity
    {
        return TaskIdentity::from(new Fields([...$run->payload, 'name' => $run->name]), 'repeatSeconds');
    }

    private function shortStatus(IncomingEvent $run): ?string
    {
        return $run->status === null ? null : Fields::shorten($run->status, self::STATUS_LENGTH);
    }
}
