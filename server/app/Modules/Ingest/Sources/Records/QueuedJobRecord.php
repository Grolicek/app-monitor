<?php

declare(strict_types=1);

namespace App\Modules\Ingest\Sources\Records;

use App\Core\Data\IncomingEvent;
use App\Core\Enums\EventType;
use App\Modules\Ingest\Reading\Fields;

final readonly class QueuedJobRecord implements RecordReader
{
    public function __construct(private RecordFactory $factory) {}

    public function read(Fields $record): ?IncomingEvent
    {
        $name = $record->text('name', 500);

        if ($name === null) {
            return null;
        }

        return $this->factory->make(
            type: EventType::QueuedJob,
            record: $record,
            groupKey: $name,
            name: $name,
            status: 'queued',
            payload: [
                'connection' => $record->text('connection'),
                'queue' => $record->text('queue'),
                'jobId' => $record->text('job_id', 64),
                ...$this->factory->origin($record),
            ],
        );
    }
}
