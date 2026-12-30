<?php

declare(strict_types=1);

namespace Monitor\Laravel\Beat;

use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Queue\DatabaseQueue;
use Illuminate\Queue\Events\Looping;
use Illuminate\Queue\QueueManager;
use Illuminate\Support\Facades\DB;
use Monitor\Laravel\Settings;
use Throwable;

/**
 * Finds the queues of the application through its settings and its running workers.
 */
final class KnownQueues
{
    public const string CACHE_KEY = 'monitor:queues';

    private const int KEEP_SECONDS = 7 * 86_400;

    private const int REFRESH_SECONDS = 3_600;

    private const int CHECK_SECONDS = 300;

    private const int MAXIMUM_FOUND = 50;

    private const array DRIVERS_WITHOUT_WORKER = ['sync', 'null', 'deferred', 'background', 'failover', ''];

    /** @var array<string, int> */
    private array $checkedAt = [];

    public function __construct(
        private readonly Cache $cache,
        private readonly Config $config,
        private readonly QueueManager $queues,
        private readonly Settings $settings,
    ) {}

    /**
     * Every worker tells which queues it serves, so nobody has to list them.
     */
    public function served(Looping $event): void
    {
        $served = "{$event->connectionName}:{$event->queue}";
        $now = time();

        if (($this->checkedAt[$served] ?? 0) + self::CHECK_SECONDS > $now) {
            return;
        }

        $this->checkedAt[$served] = $now;

        try {
            $this->remember((string) $event->connectionName, explode(',', (string) $event->queue), $now);
        } catch (Throwable) {
            return;
        }
    }

    /**
     * @return array<string, QueueTarget>
     */
    public function all(): array
    {
        if ($this->settings->queues !== []) {
            return $this->configured();
        }

        $targets = $this->ofWorkers();
        $connection = (string) $this->config->get('queue.default');

        if ($this->needsWorker($connection)) {
            $this->add($targets, new QueueTarget($connection, $this->defaultQueue($connection), hasWorker: false));

            foreach ($this->namesInDatabase($connection) as $name) {
                $this->add($targets, new QueueTarget($connection, $name, hasWorker: false));
            }
        }

        return $targets;
    }

    /**
     * @return array<string, QueueTarget>
     */
    private function configured(): array
    {
        $targets = [];

        foreach ($this->settings->queues as $entry) {
            $parts = explode(':', $entry, 2);
            $connection = isset($parts[1]) ? $parts[0] : (string) $this->config->get('queue.default');

            if ($this->needsWorker($connection)) {
                $this->add($targets, new QueueTarget($connection, $parts[1] ?? $parts[0], hasWorker: true));
            }
        }

        return $targets;
    }

    /**
     * @return array<string, QueueTarget>
     */
    private function ofWorkers(): array
    {
        $targets = [];

        foreach ($this->remembered() as $key => $seenAt) {
            [$connection, $name] = [...explode(':', $key, 2), ''];

            if ($seenAt + self::KEEP_SECONDS > time() && $name !== '' && $this->needsWorker($connection)) {
                $this->add($targets, new QueueTarget($connection, $name, hasWorker: true));
            }
        }

        return $targets;
    }

    /**
     * @param  list<string>  $names
     */
    private function remember(string $connection, array $names, int $now): void
    {
        if (! $this->needsWorker($connection)) {
            return;
        }

        $known = array_filter($this->remembered(), static fn (int $seenAt): bool => $seenAt + self::KEEP_SECONDS > $now);
        $hasChanged = false;

        foreach (array_filter(array_map(trim(...), $names)) as $name) {
            $key = "{$connection}:{$name}";

            if (($known[$key] ?? 0) + self::REFRESH_SECONDS <= $now) {
                $known[$key] = $now;
                $hasChanged = true;
            }
        }

        if ($hasChanged) {
            $this->cache->put(self::CACHE_KEY, $known, self::KEEP_SECONDS);
        }
    }

    /**
     * @return array<string, int>
     */
    private function remembered(): array
    {
        $known = $this->cache->get(self::CACHE_KEY);

        return is_array($known) ? array_filter($known, is_int(...)) : [];
    }

    /**
     * @param  array<string, QueueTarget>  $targets
     */
    private function add(array &$targets, QueueTarget $target): void
    {
        $targets[$target->key()] ??= $target;
    }

    private function needsWorker(string $connection): bool
    {
        $driver = $this->config->get("queue.connections.{$connection}.driver", '');

        return ! in_array($driver, self::DRIVERS_WITHOUT_WORKER, true);
    }

    private function defaultQueue(string $connection): string
    {
        return (string) $this->config->get("queue.connections.{$connection}.queue", 'default');
    }

    /**
     * @return list<string>
     */
    private function namesInDatabase(string $connection): array
    {
        try {
            if (! $this->queues->connection($connection) instanceof DatabaseQueue) {
                return [];
            }

            $settings = (array) $this->config->get("queue.connections.{$connection}");

            return DB::connection($settings['connection'] ?? null)
                ->table((string) $settings['table'])
                ->distinct()
                ->limit(self::MAXIMUM_FOUND)
                ->pluck('queue')
                ->map(strval(...))
                ->values()
                ->all();
        } catch (Throwable) {
            return [];
        }
    }
}
