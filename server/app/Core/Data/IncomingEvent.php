<?php

declare(strict_types=1);

namespace App\Core\Data;

use App\Core\Enums\EventType;
use Carbon\CarbonImmutable;

final readonly class IncomingEvent
{
    /**
     * @param  string  $groupKey  Stable key of the route, job, task or exception the event belongs to.
     * @param  array<string, mixed>  $payload  Details with private data already removed.
     */
    public function __construct(
        public EventType $type,
        public CarbonImmutable $occurredAt,
        public string $groupKey,
        public string $name,
        public ?string $status = null,
        public ?int $durationMicroseconds = null,
        public ?int $statusCode = null,
        public ?string $traceId = null,
        public ?string $host = null,
        public ?string $release = null,
        public array $payload = [],
    ) {}
}
