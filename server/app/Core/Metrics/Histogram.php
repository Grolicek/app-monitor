<?php

declare(strict_types=1);

namespace App\Core\Metrics;

/**
 * Logarithmic duration histogram that maps a bucket index to a count. A percentile read from it is at most 5 percent
 * away from the real value, and one histogram never holds more than 238 buckets.
 */
final class Histogram
{
    public const float GROWTH = 1.1;

    public const int MAXIMUM_MICROSECONDS = 7_000_000_000;

    public static function bucketFor(int $microseconds): int
    {
        if ($microseconds <= 1) {
            return 0;
        }

        return (int) ceil(log(min($microseconds, self::MAXIMUM_MICROSECONDS), self::GROWTH));
    }

    /**
     * Duration in microseconds below which the given percent of the measurements lie, such as 95 for the p95.
     *
     * @param  array<int|string, int>  $histogram
     */
    public static function percentile(array $histogram, float $p): ?int
    {
        $total = array_sum($histogram);

        if ($total <= 0) {
            return null;
        }

        ksort($histogram, SORT_NUMERIC);

        $rank = max(1, (int) ceil($total * min(100.0, max(0.0, $p)) / 100));
        $seen = 0;

        foreach ($histogram as $bucket => $count) {
            $seen += $count;

            if ($seen >= $rank) {
                return self::middleOf((int) $bucket);
            }
        }

        return null;
    }

    /**
     * @param  array<int|string, int>  ...$histograms
     * @return array<int, int>
     */
    public static function merge(array ...$histograms): array
    {
        $merged = [];

        foreach ($histograms as $histogram) {
            foreach ($histogram as $bucket => $count) {
                $merged[(int) $bucket] = ($merged[(int) $bucket] ?? 0) + $count;
            }
        }

        ksort($merged);

        return $merged;
    }

    private static function middleOf(int $bucket): int
    {
        if ($bucket <= 0) {
            return 1;
        }

        return (int) round(self::GROWTH ** ($bucket - 0.5));
    }
}
