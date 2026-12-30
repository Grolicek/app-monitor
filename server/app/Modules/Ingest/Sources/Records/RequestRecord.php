<?php

declare(strict_types=1);

namespace App\Modules\Ingest\Sources\Records;

use App\Core\Data\IncomingEvent;
use App\Core\Enums\EventType;
use App\Modules\Ingest\Reading\Fields;
use App\Modules\Ingest\Reading\Redactor;

final readonly class RequestRecord implements RecordReader
{
    public function __construct(private RecordFactory $factory, private Redactor $redactor) {}

    public function read(Fields $record): ?IncomingEvent
    {
        $methods = array_values(array_filter($record->list('route_methods'), is_string(...)));
        $domain = $record->text('route_domain') ?? '';
        $path = $record->text('route_path', 500) ?? '';
        $url = $record->text('url', 2000);

        return $this->factory->make(
            type: EventType::Request,
            record: $record,
            groupKey: implode('|', $methods).",{$domain},{$path}",
            name: $path === '' ? 'Unknown route' : Fields::shorten("{$this->methodLabel($methods)} {$domain}{$path}", 500),
            statusCode: $record->integer('status_code', 0, 999),
            payload: [
                'method' => $record->text('method', 20),
                'url' => $url === null ? null : $this->redactor->url($url),
                'routeName' => $record->text('route_name'),
                'routeAction' => $record->text('route_action', 500),
                'requestBytes' => $record->integer('request_size'),
                'responseBytes' => $record->integer('response_size'),
                'message' => $this->redactor->text($record->text('exception_preview', 1000)),
                ...$this->factory->counters($record),
            ],
        );
    }

    /**
     * @param  list<string>  $methods
     */
    private function methodLabel(array $methods): string
    {
        $shown = array_values(array_diff($methods, ['HEAD']));

        return count($shown) > 4 ? 'ANY' : implode('|', $shown);
    }
}
