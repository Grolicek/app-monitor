<?php

declare(strict_types=1);

namespace App\Http\Api\Resources;

use App\Http\Api\Support\Format;
use App\Models\Event;

final class EventResource
{
    public const array COLUMNS = [
        'id', 'environment_id', 'type', 'group_hash', 'name', 'status', 'status_code', 'duration_us', 'trace_id', 'host', 'release', 'occurred_at',
    ];

    /** @return array<string, mixed> */
    public static function summary(Event $event): array
    {
        return [
            'id' => $event->id,
            'type' => $event->type->value,
            'name' => $event->name,
            'status' => $event->status,
            'statusCode' => $event->status_code,
            'durationMs' => Format::milliseconds($event->duration_us),
            'occurredAt' => Format::preciseTime($event->occurred_at),
            'host' => $event->host,
            'release' => $event->release,
            'traceId' => $event->trace_id,
        ];
    }

    /**
     * @param  iterable<Event>  $related
     * @return array<string, mixed>
     */
    public static function detail(Event $event, iterable $related): array
    {
        $rows = [];

        foreach ($related as $other) {
            $rows[] = self::summary($other);
        }

        return [...self::summary($event), 'payload' => (object) $event->payload, 'related' => $rows];
    }
}
