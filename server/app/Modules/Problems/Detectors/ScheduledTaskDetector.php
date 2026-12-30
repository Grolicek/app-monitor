<?php

declare(strict_types=1);

namespace App\Modules\Problems\Detectors;

use App\Core\Contracts\Detector;
use App\Core\Data\ProblemReport;
use App\Core\Enums\ProblemKind;
use App\Core\Enums\ProblemState;
use App\Core\Enums\Severity;
use App\Models\Environment;
use App\Models\Problem;
use App\Models\ScheduledTask;
use App\Modules\Problems\Evaluation\EvaluationState;
use App\Modules\Problems\Evaluation\KeepsProblems;
use Carbon\CarbonImmutable;
use Cron\CronExpression;
use Illuminate\Support\Collection;
use Throwable;

final class ScheduledTaskDetector implements Detector, KeepsProblems
{
    private const int MICROSECONDS_PER_SECOND = 1_000_000;

    public static function key(): string
    {
        return 'scheduled_task';
    }

    /**
     * Lateness needs the list of tasks the application sends, because a task removed from the code never runs again.
     */
    public function detect(Environment $environment): iterable
    {
        $resumedAt = EvaluationState::of($environment)->resumed_at;
        $isOutageKnown = $this->isOutageKnown($environment);

        foreach ($this->relevantTasks($environment) as $task) {
            $firstMissed = $isOutageKnown ? null : $this->firstMissed($task, $environment, $resumedAt);
            $missed = $firstMissed === null ? 0 : $this->countMissed($task, $firstMissed, $environment);
            $failures = $task->consecutive_failures + $missed;

            if ($failures === 0) {
                continue;
            }

            $isCritical = $failures >= $environment->limit('task_critical_failures');
            $title = match (true) {
                $missed === 0 => 'task_failed',
                $task->running_since !== null => 'task_unfinished',
                default => 'task_missed',
            };

            yield new ProblemReport(
                kind: ProblemKind::ScheduledTask,
                fingerprint: $this->fingerprint($task),
                title: __("problems.title.{$title}", ['task' => $task->name]),
                severity: $isCritical ? Severity::Critical : Severity::Warning,
                occurredAt: CarbonImmutable::now(),
                occurrences: 0,
                context: [
                    'facts' => Facts::of($environment)
                        ->text('schedule', "{$task->cron} {$task->timezone}")
                        ->time('due', $firstMissed)
                        ->time('last_run', $task->last_run_at)
                        ->time('last_start', $task->running_since)
                        ->text('failures_in_a_row', $failures)
                        ->all(),
                ],
            );
        }
    }

    /**
     * While the whole application is silent nothing proves that its tasks run again.
     */
    public function keeps(Environment $environment, Problem $problem): bool
    {
        return $this->isOutageKnown($environment)
            && $this->relevantTasks($environment)->contains(
                fn (ScheduledTask $task): bool => $this->fingerprint($task) === $problem->fingerprint,
            );
    }

    /**
     * @return Collection<int, ScheduledTask>
     */
    private function relevantTasks(Environment $environment): Collection
    {
        $latestListing = $environment->scheduledTasks()->max('listed_at');

        return $environment->scheduledTasks()
            ->where(function ($query): void {
                $query->where('consecutive_failures', '>', 0)->orWhere('next_due_at', '<', now());
            })
            ->when($latestListing !== null, fn ($query) => $query->where('listed_at', $latestListing))
            ->orderBy('id')
            ->get()
            ->toBase();
    }

    /**
     * An official record arrives when the task ends, so the usual duration of the task is no delay.
     */
    private function firstMissed(ScheduledTask $task, Environment $environment, ?CarbonImmutable $resumedAt): ?CarbonImmutable
    {
        $due = $task->next_due_at;

        if ($due === null || $task->listed_at === null || $task->isRunning()) {
            return null;
        }

        if ($resumedAt !== null && $due->isBefore($resumedAt)) {
            $due = $this->dueAfter($task, $resumedAt);
        }

        return $due !== null && $due->isBefore($this->lateSince($task, $environment)) ? $due : null;
    }

    private function countMissed(ScheduledTask $task, CarbonImmutable $firstMissed, Environment $environment): int
    {
        $lateSince = $this->lateSince($task, $environment);
        $enough = max(1, (int) $environment->limit('task_critical_failures'));
        $due = $firstMissed;
        $missed = 0;

        while ($due !== null && $due->isBefore($lateSince) && $missed < $enough) {
            $missed++;
            $due = $this->dueAfter($task, $due);
        }

        return $missed;
    }

    private function lateSince(ScheduledTask $task, Environment $environment): CarbonImmutable
    {
        return CarbonImmutable::now()
            ->subMinutes((int) $environment->limit('task_late_minutes'))
            ->subSeconds(intdiv((int) $task->last_duration_us, self::MICROSECONDS_PER_SECOND));
    }

    private function dueAfter(ScheduledTask $task, CarbonImmutable $moment): ?CarbonImmutable
    {
        try {
            $next = (new CronExpression($task->cron))->getNextRunDate($moment, 0, false, $task->timezone);
        } catch (Throwable) {
            return null;
        }

        return CarbonImmutable::instance($next)->utc();
    }

    private function isOutageKnown(Environment $environment): bool
    {
        $silentSince = now()->subMinutes((int) $environment->limit('silence_minutes'));

        if ($environment->last_event_at === null || $environment->last_event_at->isAfter($silentSince)) {
            return false;
        }

        return Problem::query()
            ->where('environment_id', $environment->id)
            ->where('kind', ProblemKind::Silence)
            ->whereNot('state', ProblemState::Resolved)
            ->exists();
    }

    private function fingerprint(ScheduledTask $task): string
    {
        return self::key().':'.$task->group_hash;
    }
}
