<?php

declare(strict_types=1);

namespace App\Modules\SelfCheck;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\Repository;

/**
 * The scheduler leaves its time here every minute, so everybody else can see that it runs.
 */
final readonly class SchedulerPulse
{
    private const string KEY = 'self-check:scheduler';

    private const int LATE_AFTER_MINUTES = 3;

    public function __construct(private Repository $cache) {}

    public function beat(): void
    {
        $this->cache->forever(self::KEY, CarbonImmutable::now()->getTimestamp());
    }

    public function lastBeat(): ?CarbonImmutable
    {
        $timestamp = $this->cache->get(self::KEY);

        return is_int($timestamp) ? CarbonImmutable::createFromTimestampUTC($timestamp) : null;
    }

    public function isLate(): bool
    {
        return $this->lastBeat()?->isBefore(CarbonImmutable::now()->subMinutes(self::LATE_AFTER_MINUTES)) ?? true;
    }
}
