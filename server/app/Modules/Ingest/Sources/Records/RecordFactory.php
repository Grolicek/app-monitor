<?php

declare(strict_types=1);

namespace App\Modules\Ingest\Sources\Records;

use App\Core\Data\IncomingEvent;
use App\Core\Enums\EventType;
use App\Modules\Ingest\Reading\Fields;
use App\Modules\Ingest\Reading\Redactor;

/**
 * Fills the parts that every official record shares.
 */
final readonly class RecordFactory
{
    public const int MAXIMUM_DURATION = 2_592_000_000_000;

    public function __construct(private Redactor $redactor) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public function make(
        EventType $type,
        Fields $record,
        string $groupKey,
        string $name,
        ?string $status = null,
        ?int $statusCode = null,
        array $payload = [],
    ): ?IncomingEvent {
        $occurredAt = $record->pastMoment('timestamp');

        if ($occurredAt === null) {
            return null;
        }

        $user = $this->redactor->opaqueUser($record->text('user'));

        return new IncomingEvent(
            type: $type,
            occurredAt: $occurredAt,
            groupKey: $groupKey,
            name: $name,
            status: $status,
            durationMicroseconds: $record->integer('duration', 0, self::MAXIMUM_DURATION),
            statusCode: $statusCode,
            traceId: $record->text('trace_id', 64),
            host: $record->text('server'),
            release: $record->text('deploy'),
            payload: array_filter([...$payload, 'user' => $user], static fn (mixed $value): bool => $value !== null),
        );
    }

    /**
     * @return array<string, int>
     */
    public function counters(Fields $record): array
    {
        $names = [
            'exceptions' => 'exceptions',
            'logs' => 'logs',
            'queries' => 'queries',
            'lazy_loads' => 'lazyLoads',
            'jobs_queued' => 'jobsQueued',
            'mail' => 'mail',
            'notifications' => 'notifications',
            'outgoing_requests' => 'outgoingRequests',
            'cache_events' => 'cacheEvents',
            'peak_memory_usage' => 'peakMemoryBytes',
        ];
        $counters = [];

        foreach ($names as $field => $name) {
            $value = $record->integer($field, 0, PHP_INT_MAX >> 11);

            if ($value !== null && $value !== 0) {
                $counters[$name] = $value;
            }
        }

        return $counters;
    }

    /**
     * Describe the request, job or command around a record without the arguments of a command.
     *
     * @return array<string, string|null>
     */
    public function origin(Fields $record): array
    {
        $source = $record->text('execution_source', 30);
        $preview = $record->text('execution_preview', 500);

        if ($preview !== null) {
            $preview = match ($source) {
                'command' => explode(' ', $preview, 2)[0],
                'job' => $preview,
                default => $this->redactor->url($preview),
            };
        }

        return ['origin' => $source, 'originName' => $preview];
    }
}
