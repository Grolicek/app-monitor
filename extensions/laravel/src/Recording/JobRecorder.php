<?php

declare(strict_types=1);

namespace Monitor\Laravel\Recording;

use Illuminate\Contracts\Queue\Job;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Events\JobReleasedAfterException;
use Monitor\Laravel\Beat\QueueHeartbeat;
use Monitor\Laravel\Support\QueueName;
use Throwable;

final class JobRecorder
{
    public const string TRACE_KEY = 'monitorTraceId';

    private const string SYNC = 'sync';

    private ?string $jobId = null;

    private int $attempt = 1;

    public function __construct(private readonly Recorder $recorder, private readonly QueueName $names) {}

    public function processing(JobProcessing $event): void
    {
        try {
            if ($event->connectionName === self::SYNC) {
                return;
            }

            $name = $event->job->resolveName();
            $traceId = $event->job->payload()[self::TRACE_KEY] ?? null;
            $this->recorder->finish();
            $this->recorder->begin('job', $name, is_string($traceId) ? $traceId : null);
            $this->jobId = (string) $event->job->uuid();
            $this->attempt = $event->job->attempts();
            memory_reset_peak_usage();
        } catch (Throwable) {
            return;
        }
    }

    public function attempted(JobProcessed|JobReleasedAfterException|JobFailed $event): void
    {
        try {
            if ($event->connectionName === self::SYNC || $this->jobId === null) {
                return;
            }

            $jobId = $this->jobId;
            $this->jobId = null;
            $this->record($event->job, $jobId, $event->exception ?? null);
        } catch (Throwable) {
            return;
        }
    }

    private function record(Job $job, string $jobId, ?Throwable $exception): void
    {
        $name = $job->resolveName();

        if ($name === QueueHeartbeat::class || $this->recorder->ignores($name)) {
            return;
        }

        $execution = $this->recorder->execution();
        $connection = $job->getConnectionName();

        $this->recorder->recordExecution('job-attempt', $execution->startedAt, $name, [
            'user' => '',
            'job_id' => $jobId,
            'attempt_id' => $execution->traceId(),
            'attempt' => $this->attempt,
            'name' => $name,
            'connection' => $connection,
            'queue' => $this->names->plain($connection, $job->getQueue()),
            'status' => match (true) {
                $job->hasFailed() => 'failed',
                $job->isReleased() => 'released',
                default => 'processed',
            },
            'duration' => $execution->elapsedMicroseconds(),
            'exceptions' => $execution->exceptions + ($exception === null ? 0 : 1),
            'peak_memory_usage' => memory_get_peak_usage(true),
            'exception_preview' => mb_strcut($exception?->getMessage() ?? $execution->exceptionMessage, 0, 255),
        ]);
    }
}
