<?php

declare(strict_types=1);

namespace Monitor\Laravel\Recording;

use Illuminate\Console\Events\ScheduledBackgroundTaskFinished;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Console\Events\ScheduledTaskSkipped;
use Illuminate\Console\Events\ScheduledTaskStarting;
use Illuminate\Console\Scheduling\Event;
use Monitor\Laravel\Beat\Beat;
use Monitor\Laravel\Support\TaskDescription;
use Throwable;
use UnitEnum;

final class TaskRecorder
{
    private const string OTHER_SERVER = 'RanOnAnotherServer';

    private bool $isRunning = false;

    public function __construct(private readonly Recorder $recorder, private readonly string $basePath) {}

    public function starting(ScheduledTaskStarting $event): void
    {
        try {
            $this->recorder->finish();
            $execution = $this->recorder->begin('schedule', TaskDescription::of($event->task, $this->basePath)->name);
            $this->isRunning = true;
            memory_reset_peak_usage();
            $this->announce($event->task, $execution);
        } catch (Throwable) {
            return;
        }
    }

    /**
     * The start leaves at once, so the monitor does not take a long run for a missed one.
     */
    private function announce(Event $task, Execution $execution): void
    {
        $this->record($task, 'started', $execution->startedAt, null, '');
        $this->recorder->flush();
    }

    /**
     * A task in the background only started here, its end is reported by its own process.
     */
    public function finished(ScheduledTaskFinished $event): void
    {
        if ($event->task->runInBackground) {
            $this->isRunning = false;

            return;
        }

        $exitCode = (int) $event->task->exitCode;
        $this->complete($event->task, $exitCode === 0 ? 'processed' : 'failed', self::exitMessage($exitCode));
    }

    public function failed(ScheduledTaskFailed $event): void
    {
        $this->complete($event->task, 'failed', $event->exception->getMessage());
    }

    public function skipped(ScheduledTaskSkipped $event): void
    {
        $reason = $event->reason ?? null;

        if ($reason instanceof UnitEnum && $reason->name === self::OTHER_SERVER) {
            return;
        }

        $this->record($event->task, 'skipped', microtime(true), 0, '');
    }

    public function finishedInBackground(ScheduledBackgroundTaskFinished $event): void
    {
        $exitCode = (int) $event->task->exitCode;
        $seconds = (float) ($event->runtime ?? 0);

        $this->record(
            $event->task,
            $exitCode === 0 ? 'processed' : 'failed',
            microtime(true) - $seconds,
            (int) round($seconds * 1_000_000),
            self::exitMessage($exitCode),
        );
    }

    private function complete(Event $task, string $status, string $message): void
    {
        if (! $this->isRunning) {
            return;
        }

        $this->isRunning = false;
        $execution = $this->recorder->execution();
        $this->record($task, $status, $execution->startedAt, $execution->elapsedMicroseconds(), $message);
    }

    private function record(Event $task, string $status, float $startedAt, ?int $duration, string $message): void
    {
        try {
            $description = TaskDescription::of($task, $this->basePath);

            if ($description->name === Beat::TASK_NAME || $this->recorder->ignores($description->name)) {
                return;
            }

            $this->recorder->recordExecution('scheduled-task', $startedAt, $description->group(), [
                'name' => $description->name,
                'cron' => $description->cron,
                'timezone' => $description->timezone,
                'repeat_seconds' => $description->repeatSeconds,
                'without_overlapping' => $task->withoutOverlapping,
                'on_one_server' => $task->onOneServer,
                'run_in_background' => $task->runInBackground,
                'even_in_maintenance_mode' => $task->evenInMaintenanceMode,
                'status' => $status,
                'duration' => $duration,
                'exceptions' => $status === 'failed' ? 1 : 0,
                'peak_memory_usage' => memory_get_peak_usage(true),
                'exception_preview' => mb_strcut($message, 0, 255),
            ]);
        } catch (Throwable) {
            return;
        }
    }

    private static function exitMessage(int $exitCode): string
    {
        return $exitCode === 0 ? '' : "The command ended with exit code {$exitCode}.";
    }
}
