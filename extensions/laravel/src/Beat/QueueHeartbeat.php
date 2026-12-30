<?php

declare(strict_types=1);

namespace Monitor\Laravel\Beat;

use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Queue\ShouldQueue;
use Monitor\Laravel\Recording\Recorder;
use Monitor\Laravel\Support\Moment;

/**
 * Travels through a queue once a minute and proves that a worker takes jobs from it.
 */
final class QueueHeartbeat implements ShouldQueue
{
    public int $tries = 1;

    public int $timeout = 30;

    public function __construct(
        public readonly string $sentThrough,
        public readonly string $sentTo,
    ) {}

    public static function waitingKey(QueueTarget $target): string
    {
        return "monitor:heartbeat:{$target->key()}";
    }

    public function handle(Recorder $recorder, Cache $cache): void
    {
        $recorder->sendNow([[
            't' => 'monitor-queues',
            'heartbeats' => [['connection' => $this->sentThrough, 'name' => $this->sentTo, 'at' => Moment::now()]],
        ]]);

        $cache->forget(self::waitingKey(new QueueTarget($this->sentThrough, $this->sentTo, hasWorker: true)));
    }
}
