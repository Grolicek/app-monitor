<?php

declare(strict_types=1);

namespace App\Modules\Ingest\Sources;

use App\Core\Contracts\Source;
use App\Core\Data\IncomingEvent;
use App\Models\Environment;
use App\Modules\Ingest\Reading\Fields;
use App\Modules\Ingest\Sources\Records\CommandRecord;
use App\Modules\Ingest\Sources\Records\ExceptionRecord;
use App\Modules\Ingest\Sources\Records\JobAttemptRecord;
use App\Modules\Ingest\Sources\Records\LogRecord;
use App\Modules\Ingest\Sources\Records\OutgoingRequestRecord;
use App\Modules\Ingest\Sources\Records\QueuedJobRecord;
use App\Modules\Ingest\Sources\Records\RecordReader;
use App\Modules\Ingest\Sources\Records\RequestRecord;
use App\Modules\Ingest\Sources\Records\ScheduledTaskRecord;

/**
 * Everything that is specific to the records of the official Laravel agent.
 */
final readonly class NightwatchSource implements Source
{
    /** @var array<string, RecordReader|JsonEventReader> */
    private array $readers;

    public function __construct(
        RequestRecord $request,
        ExceptionRecord $exception,
        QueuedJobRecord $queuedJob,
        JobAttemptRecord $jobAttempt,
        ScheduledTaskRecord $scheduledTask,
        CommandRecord $command,
        OutgoingRequestRecord $outgoingRequest,
        LogRecord $log,
        JsonEventReader $event,
    ) {
        $this->readers = [
            'request' => $request,
            'exception' => $exception,
            'queued-job' => $queuedJob,
            'job-attempt' => $jobAttempt,
            'scheduled-task' => $scheduledTask,
            'command' => $command,
            'outgoing-request' => $outgoingRequest,
            'log' => $log,
            'monitor-event' => $event,
        ];
    }

    public static function key(): string
    {
        return 'nightwatch';
    }

    /**
     * @param  array<string, mixed>  $delivery
     * @return iterable<IncomingEvent>
     */
    public function read(Environment $environment, array $delivery): iterable
    {
        foreach (Fields::from($delivery)->list('records') as $record) {
            $type = is_array($record) ? $record['t'] ?? null : null;
            $reader = is_string($type) ? $this->readers[$type] ?? null : null;
            $event = $reader?->read(new Fields($record));

            if ($event !== null) {
                yield $event;
            }
        }
    }
}
