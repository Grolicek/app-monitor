<?php

declare(strict_types=1);

namespace App\Modules\Ingest\Sources\Records;

use App\Core\Data\IncomingEvent;
use App\Core\Enums\EventType;
use App\Modules\Ingest\Reading\ExceptionReader;
use App\Modules\Ingest\Reading\Fields;

final readonly class ExceptionRecord implements RecordReader
{
    public function __construct(private RecordFactory $factory, private ExceptionReader $exceptions) {}

    public function read(Fields $record): ?IncomingEvent
    {
        $exception = $this->exceptions->read($record);

        if ($exception === null) {
            return null;
        }

        return $this->factory->make(
            type: EventType::Exception,
            record: $record,
            groupKey: $exception['groupKey'],
            name: $exception['name'],
            status: $record->boolean('handled') === true ? 'handled' : 'unhandled',
            payload: [
                ...$exception['payload'],
                ...$this->factory->origin($record),
                'phpVersion' => $record->text('php_version', 30),
                'laravelVersion' => $record->text('laravel_version', 30),
            ],
        );
    }
}
