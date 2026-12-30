<?php

declare(strict_types=1);

namespace Monitor\Laravel\Beat;

final readonly class QueueTarget
{
    /**
     * @param  bool  $hasWorker  A worker is expected here, so a heartbeat may be sent through the queue.
     */
    public function __construct(
        public string $connection,
        public string $name,
        public bool $hasWorker,
    ) {}

    public function key(): string
    {
        return "{$this->connection}:{$this->name}";
    }
}
