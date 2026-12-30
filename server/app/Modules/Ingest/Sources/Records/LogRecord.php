<?php

declare(strict_types=1);

namespace App\Modules\Ingest\Sources\Records;

use App\Core\Data\IncomingEvent;
use App\Core\Enums\EventType;
use App\Modules\Ingest\Reading\ExceptionReader;
use App\Modules\Ingest\Reading\Fields;
use App\Modules\Ingest\Reading\Redactor;

final readonly class LogRecord implements RecordReader
{
    public function __construct(private RecordFactory $factory, private Redactor $redactor) {}

    public function read(Fields $record): ?IncomingEvent
    {
        $message = $this->redactor->text($record->text('message', 2000));

        if ($message === null) {
            return null;
        }

        $level = strtolower($record->text('level', 30) ?? 'info');

        return $this->factory->make(
            type: EventType::Log,
            record: $record,
            groupKey: "log|{$level}|".ExceptionReader::stableMessage($message),
            name: Fields::shorten($message, 300),
            status: $level,
            payload: ['message' => $message, ...$this->factory->origin($record)],
        );
    }
}
