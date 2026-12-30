<?php

declare(strict_types=1);

namespace App\Http\Api\Queries;

use App\Core\Enums\ServiceStatus;
use App\Http\Api\Support\Format;
use App\Models\Environment;
use App\Models\ScheduledTask;
use Carbon\CarbonImmutable;

final class TasksQuery
{
    /** @return list<array<string, mixed>> */
    public function read(Environment $environment): array
    {
        $tasks = $environment->scheduledTasks()->orderBy('name')->orderBy('id')->get();

        return array_values($tasks->map(fn (ScheduledTask $task): array => [
            'id' => $task->id,
            'groupHash' => $task->group_hash,
            'name' => $task->name,
            'cron' => $task->cron,
            'timezone' => $task->timezone,
            'status' => $this->status($task, $environment)->value,
            'lastStatus' => $task->last_status,
            'lastRunAt' => Format::time($task->last_run_at),
            'lastDurationMs' => Format::milliseconds($task->last_duration_us),
            'runningSince' => $task->isRunning() ? Format::time($task->running_since) : null,
            'nextDueAt' => Format::time($task->next_due_at),
            'consecutiveFailures' => $task->consecutive_failures,
        ])->all());
    }

    private function status(ScheduledTask $task, Environment $environment): ServiceStatus
    {
        $lateSince = CarbonImmutable::now()->subMinutes((int) $environment->limit('task_late_minutes'));
        $isLate = ! $task->isRunning() && ($task->next_due_at?->isBefore($lateSince) ?? false);

        return match (true) {
            $task->consecutive_failures >= $environment->limit('task_critical_failures') => ServiceStatus::Critical,
            $task->last_status === 'failed', $isLate => ServiceStatus::Warning,
            $task->last_run_at === null && ! $task->isRunning() => ServiceStatus::Unknown,
            default => ServiceStatus::Ok,
        };
    }
}
