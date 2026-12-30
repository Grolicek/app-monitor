<?php

declare(strict_types=1);

namespace App\Modules\Ingest\Recording;

use App\Core\Data\IncomingEvent;
use App\Models\Environment;
use App\Models\ScheduledTask;
use App\Modules\Ingest\Reading\Fields;
use App\Modules\Ingest\Reading\TaskIdentity;
use App\Modules\Ingest\Storage\GroupHash;

/**
 * Applies the runs of scheduled tasks to the task list.
 */
final class TaskRunRecorder
{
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

        $tasks = $this->tasks($environment, $runsByTask);

        foreach ($tasks as $task) {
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

        $task->last_run_at = $occurredAt;
        $task->last_status = $run->status;
        $task->last_duration_us = $run->durationMicroseconds;
        $task->consecutive_failures = $run->status === 'failed' ? $task->consecutive_failures + 1 : 0;
        $this->moveDueDate($task, $run);
    }

    /**
     * Servers that lose the race for a task on one server report a skip after the real run, which says nothing new.
     */
    private function skip(ScheduledTask $task, IncomingEvent $run): void
    {
        if ($task->next_due_at !== null && $run->occurredAt->isBefore($task->next_due_at)) {
            return;
        }

        $task->last_status = $run->status;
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
}
