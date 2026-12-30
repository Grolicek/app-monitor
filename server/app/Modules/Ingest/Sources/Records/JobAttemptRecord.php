<?php

declare(strict_types=1);

namespace App\Modules\Ingest\Sources\Records;

use App\Core\Data\IncomingEvent;
use App\Core\Enums\EventType;
use App\Modules\Ingest\Reading\Fields;
use App\Modules\Ingest\Reading\Redactor;

final readonly class JobAttemptRecord implements RecordReader
{
    public function __construct(private RecordFactory $factory, private Redactor $redactor) {}

    public function read(Fields $record): ?IncomingEvent
    {
        $name = $record->text('name', 500);
        $status = $record->text('status', 30);

        if ($name === null || $status === null) {
            return null;
        }

        return $this->factory->make(
            type: EventType::JobAttempt,
            record: $record,
            groupKey: $name,
            name: $name,
            status: $status,
            payload: [
                'connection' => $record->text('connection'),
                'queue' => $record->text('queue'),
                'jobId' => $record->text('job_id', 64),
                'attempt' => $record->integer('attempt'),
                'message' => $this->redactor->text($record->text('exception_preview', 1000)),
                ...$this->factory->counters($record),
            ],
        );
    }
}
