<?php

declare(strict_types=1);

namespace App\Core\Contracts;

use App\Core\Data\IncomingEvent;
use App\Core\Enums\EventType;
use App\Models\Environment;
use App\Models\Event;
use Carbon\CarbonImmutable;

interface EventStore
{
    /**
     * @param  iterable<IncomingEvent>  $events
     */
    public function append(Environment $environment, iterable $events): int;

    /**
     * Newest events first, older than the cursor when one is given.
     *
     * @return list<Event>
     */
    public function latest(Environment $environment, ?EventType $type = null, ?string $groupHash = null, ?int $beforeId = null, int $limit = 50): array;

    public function prune(CarbonImmutable $before): int;
}
