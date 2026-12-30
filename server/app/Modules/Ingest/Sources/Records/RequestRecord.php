<?php

declare(strict_types=1);

namespace App\Modules\Ingest\Sources\Records;

use App\Core\Data\IncomingEvent;
use App\Core\Enums\EventType;
use App\Modules\Ingest\Reading\Fields;
use App\Modules\Ingest\Reading\Redactor;

final readonly class RequestRecord implements RecordReader
{
    private const int MAXIMUM_METHODS = 10;

    private const int MAXIMUM_METHOD_LENGTH = 20;

    public function __construct(private RecordFactory $factory, private Redactor $redactor) {}

    public function read(Fields $record): ?IncomingEvent
    {
        $methods = $this->methods($record);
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

    /**
     * @return list<string>
     */
    private function methods(Fields $record): array
    {
        $names = new Fields($record->list('route_methods'));
        $methods = array_map(
            static fn (int $index): ?string => $names->text((string) $index, self::MAXIMUM_METHOD_LENGTH),
            range(0, self::MAXIMUM_METHODS - 1),
        );

        return array_values(array_filter($methods, is_string(...)));
    }
}
