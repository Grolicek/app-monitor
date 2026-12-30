<?php

declare(strict_types=1);

namespace Monitor\Laravel\Health\Checks;

use Illuminate\Contracts\Cache\Repository as Cache;
use Monitor\Laravel\Beat\Beat;
use Monitor\Laravel\Health\HealthCheck;
use Monitor\Laravel\Health\HealthResult;

final readonly class SchedulerCheck implements HealthCheck
{
    private const int LONGEST_PAUSE_SECONDS = 180;

    public function __construct(private Cache $cache) {}

    public function name(): string
    {
        return 'scheduler:lastRun';
    }

    public function run(): HealthResult
    {
        $ranAt = $this->cache->get(Beat::RAN_AT_KEY);

        if (! is_numeric($ranAt)) {
            return HealthResult::warn('The scheduler has not run yet.');
        }

        $pause = max(0, time() - (int) $ranAt);

        return $pause > self::LONGEST_PAUSE_SECONDS
            ? HealthResult::fail('The scheduler does not run.', $pause, 's')
            : HealthResult::pass($pause, 's');
    }
}
