<?php

declare(strict_types=1);

namespace Monitor\Laravel\Beat;

use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Queue\Queue;
use Illuminate\Queue\QueueManager;
use Illuminate\Queue\RedisQueue;
use Throwable;

final readonly class QueueMeter
{
    private const int REMEMBER_SECONDS = 86_400;

    public function __construct(private QueueManager $queues, private Cache $cache) {}

    /**
     * @return array{connection: string, name: string, waiting: int, delayed: int, reserved: int, oldestDueSeconds: int}|null
     */
    public function measure(QueueTarget $target): ?array
    {
        try {
            $queue = $this->queues->connection($target->connection);

            return [
                'connection' => $target->connection,
                'name' => $target->name,
                'waiting' => (int) ($this->ask($queue, 'pendingSize', $target) ?? $queue->size($target->name)),
                'delayed' => (int) $this->ask($queue, 'delayedSize', $target),
                'reserved' => (int) $this->ask($queue, 'reservedSize', $target),
                'oldestDueSeconds' => $this->oldestDueSeconds($queue, $target),
            ];
        } catch (Throwable) {
            return null;
        }
    }

    private function oldestDueSeconds(Queue $queue, QueueTarget $target): int
    {
        if ($queue instanceof RedisQueue) {
            return max(0, $this->ageOfNextRedisJob($queue, $target), $this->ageOfDueRedisJob($queue, $target));
        }

        $dueAt = $this->ask($queue, 'creationTimeOfOldestPendingJob', $target);

        return is_numeric($dueAt) ? max(0, time() - (int) $dueAt) : 0;
    }

    /**
     * Drivers of other packages may know the total size only.
     */
    private function ask(object $queue, string $question, QueueTarget $target): mixed
    {
        return method_exists($queue, $question) ? $queue->{$question}($target->name) : null;
    }

    /**
     * A repeated job keeps its first creation time, so its wait counts from the moment it was first seen in front.
     */
    private function ageOfNextRedisJob(RedisQueue $queue, QueueTarget $target): int
    {
        $payload = $queue->getConnection()->lindex($queue->getQueue($target->name), 0);
        $job = is_string($payload) ? json_decode($payload, true) : null;

        if (! is_array($job)) {
            return 0;
        }

        $isFirstAttempt = (int) ($job['attempts'] ?? 0) === 0;

        if ($isFirstAttempt && is_numeric($job['createdAt'] ?? null)) {
            return time() - (int) $job['createdAt'] - (int) ($job['delay'] ?? 0);
        }

        $id = md5($payload);
        $key = "monitor:front:{$target->key()}";
        $front = $this->cache->get($key);

        if (! is_array($front) || ($front['id'] ?? null) !== $id) {
            $front = ['id' => $id, 'seenAt' => time()];
            $this->cache->put($key, $front, self::REMEMBER_SECONDS);
        }

        return time() - (int) $front['seenAt'];
    }

    /**
     * A delayed job stays in its own set past its due time when no worker asks for it.
     */
    private function ageOfDueRedisJob(RedisQueue $queue, QueueTarget $target): int
    {
        $due = $queue->getConnection()->zrangebyscore($queue->getQueue($target->name).':delayed', '-inf', (string) time(), [
            'withscores' => true,
            'limit' => ['offset' => 0, 'count' => 1],
        ]);
        $dueAt = is_array($due) ? reset($due) : false;

        return is_numeric($dueAt) ? time() - (int) $dueAt : 0;
    }
}
