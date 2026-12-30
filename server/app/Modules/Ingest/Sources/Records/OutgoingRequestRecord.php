<?php

declare(strict_types=1);

namespace App\Modules\Ingest\Sources\Records;

use App\Core\Data\IncomingEvent;
use App\Core\Enums\EventType;
use App\Modules\Ingest\Reading\Fields;
use App\Modules\Ingest\Reading\Redactor;

final readonly class OutgoingRequestRecord implements RecordReader
{
    public function __construct(private RecordFactory $factory, private Redactor $redactor) {}

    public function read(Fields $record): ?IncomingEvent
    {
        $host = $record->text('host');

        if ($host === null) {
            return null;
        }

        $url = $record->text('url', 2000);

        return $this->factory->make(
            type: EventType::OutgoingRequest,
            record: $record,
            groupKey: $host,
            name: $host,
            statusCode: $record->integer('status_code', 0, 999),
            payload: [
                'method' => $record->text('method', 20),
                'url' => $url === null ? null : $this->redactor->url($url),
                'requestBytes' => $record->integer('request_size'),
                'responseBytes' => $record->integer('response_size'),
                ...$this->factory->origin($record),
            ],
        );
    }
}
