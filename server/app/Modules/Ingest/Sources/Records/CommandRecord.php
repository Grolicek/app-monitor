<?php

declare(strict_types=1);

namespace App\Modules\Ingest\Sources\Records;

use App\Core\Data\IncomingEvent;
use App\Core\Enums\EventType;
use App\Modules\Ingest\Reading\Fields;
use App\Modules\Ingest\Reading\Redactor;

final readonly class CommandRecord implements RecordReader
{
    public function __construct(private RecordFactory $factory, private Redactor $redactor) {}

    public function read(Fields $record): ?IncomingEvent
    {
        $name = $record->text('name', 500);

        if ($name === null) {
            return null;
        }

        $exitCode = $record->integer('exit_code', 0, 255) ?? 0;

        return $this->factory->make(
            type: EventType::Command,
            record: $record,
            groupKey: $name,
            name: $name,
            status: $exitCode === 0 ? 'processed' : 'failed',
            payload: [
                'class' => $record->text('class', 500),
                'exitCode' => $exitCode,
                'message' => $this->redactor->text($record->text('exception_preview', 1000)),
                ...$this->factory->counters($record),
            ],
        );
    }
}
