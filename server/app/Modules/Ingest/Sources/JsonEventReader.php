<?php

declare(strict_types=1);

namespace App\Modules\Ingest\Sources;

use App\Core\Data\IncomingEvent;
use App\Core\Enums\EventType;
use App\Modules\Ingest\Reading\Attributes;
use App\Modules\Ingest\Reading\ExceptionReader;
use App\Modules\Ingest\Reading\Fields;
use App\Modules\Ingest\Reading\Redactor;
use App\Modules\Ingest\Reading\TaskIdentity;
use App\Modules\Ingest\Sources\Records\RecordFactory;
use Carbon\CarbonImmutable;

/**
 * Reads one plain JSON event of any application.
 */
final readonly class JsonEventReader
{
    private const float MAXIMUM_MILLISECONDS = RecordFactory::MAXIMUM_DURATION / 1000;

    public function __construct(
        private Attributes $attributes,
        private ExceptionReader $exceptions,
        private Redactor $redactor,
    ) {}

    public function read(Fields $event): ?IncomingEvent
    {
        $type = EventType::tryFrom($event->text('type', 30) ?? '');
        $occurredAt = $event->has('occurredAt') ? $event->pastMoment('occurredAt') : CarbonImmutable::now('UTC');

        if ($type === null || $occurredAt === null) {
            return null;
        }

        $exception = $event->has('exception') ? $this->exceptions->read(Fields::from($event->list('exception'))) : null;
        $name = $this->redactor->text($event->text('name', 500)) ?? $exception['name'] ?? null;

        if ($name === null || ($type === EventType::Exception && $exception === null)) {
            return null;
        }

        return new IncomingEvent(
            type: $type,
            occurredAt: $occurredAt,
            groupKey: $this->groupKey($type, $event, $exception['groupKey'] ?? null, $name),
            name: $name,
            status: $event->text('status', 30),
            durationMicroseconds: $this->duration($event),
            statusCode: $event->integer('statusCode', 0, 999),
            traceId: $event->text('traceId', 64),
            host: $event->text('host'),
            release: $event->text('release'),
            payload: [
                ...$this->attributes->clean($event->list('attributes')),
                ...$exception['payload'] ?? [],
            ],
        );
    }

    private function groupKey(EventType $type, Fields $event, ?string $exceptionKey, string $name): string
    {
        $group = $event->text('group', 500);

        if ($group !== null) {
            return $group;
        }

        if ($type === EventType::Exception && $exceptionKey !== null) {
            return $exceptionKey;
        }

        if ($type === EventType::ScheduledTask) {
            $attributes = new Fields([...$event->list('attributes'), 'name' => $event->text('name', 1000)]);

            return TaskIdentity::from($attributes, 'repeatSeconds')?->groupKey() ?? $name;
        }

        return $name;
    }

    private function duration(Fields $event): ?int
    {
        $milliseconds = $event->number('durationMs', 0, self::MAXIMUM_MILLISECONDS);

        return $milliseconds === null ? null : (int) round($milliseconds * 1000);
    }
}
