<?php

declare(strict_types=1);

namespace App\Http\Api\Support;

use Carbon\CarbonInterface;

final class Format
{
    private const int MICROSECONDS_PER_MILLISECOND = 1000;

    public static function time(?CarbonInterface $time): ?string
    {
        return $time?->toImmutable()->utc()->toIso8601ZuluString();
    }

    public static function preciseTime(CarbonInterface $time): string
    {
        return $time->toImmutable()->utc()->toIso8601ZuluString('millisecond');
    }

    public static function milliseconds(int|float|null $microseconds): ?float
    {
        return $microseconds === null ? null : round($microseconds / self::MICROSECONDS_PER_MILLISECOND, 2);
    }

    public static function average(int $sumMicroseconds, int $count): ?float
    {
        return $count === 0 ? null : self::milliseconds($sumMicroseconds / $count);
    }
}
