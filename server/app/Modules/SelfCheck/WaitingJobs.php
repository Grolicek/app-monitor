<?php

declare(strict_types=1);

namespace App\Modules\SelfCheck;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\Factory;
use Illuminate\Queue\DatabaseQueue;
use Illuminate\Support\Facades\DB;

final readonly class WaitingJobs
{
    private const int LATE_AFTER_MINUTES = 5;

    public function __construct(private Factory $queues) {}

    /**
     * Since when the oldest due job waits, without the jobs that are meant to start later.
     */
    public function oldestDueSince(): ?CarbonImmutable
    {
        $queue = $this->queues->connection();
        $timestamp = $queue instanceof DatabaseQueue
            ? $this->oldestStoredJob()
            : $queue->creationTimeOfOldestPendingJob();

        return is_numeric($timestamp) ? CarbonImmutable::createFromTimestampUTC((int) $timestamp) : null;
    }

    public function isLate(?CarbonImmutable $oldestDueSince): bool
    {
        return $oldestDueSince?->isBefore(CarbonImmutable::now()->subMinutes(self::LATE_AFTER_MINUTES)) ?? false;
    }

    private function oldestStoredJob(): mixed
    {
        $config = config('queue.connections.'.config('queue.default'));

        return DB::connection($config['connection'] ?? null)
            ->table($config['table'])
            ->whereNull('reserved_at')
            ->where('available_at', '<=', CarbonImmutable::now()->getTimestamp())
            ->min('available_at');
    }
}
