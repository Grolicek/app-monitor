<?php

declare(strict_types=1);

namespace App\Console\Demo;

use App\Core\Metrics\Histogram;

/**
 * Spread of the durations around a usual value, prepared once and then drawn for any number of events.
 */
final readonly class DurationShape
{
    private const int SAMPLES = 400;

    private const float SPREAD = 0.45;

    /** @var array<int, float> */
    private array $shares;

    /** @var non-empty-list<int> */
    private array $samples;

    public function __construct(private DemoRandom $random, float $usualMilliseconds)
    {
        $samples = [];
        $counts = [];

        for ($index = 0; $index < self::SAMPLES; $index++) {
            $duration = (int) round($usualMilliseconds * 1000 * exp(self::SPREAD * $random->normal()));
            $samples[] = $duration;
            $bucket = Histogram::bucketFor($duration);
            $counts[$bucket] = ($counts[$bucket] ?? 0) + 1;
        }

        $this->samples = $samples;
        $this->shares = array_map(fn (int $count): float => $count / self::SAMPLES, $counts);
    }

    public function one(): int
    {
        return $this->random->pick($this->samples);
    }

    /** @return array{sum: int, histogram: array<int, int>} */
    public function many(int $count, float $slowdown = 1.0): array
    {
        $histogram = [];
        $sum = 0;

        if ($count <= 12) {
            for ($index = 0; $index < $count; $index++) {
                $duration = (int) round($this->one() * $slowdown);
                $bucket = Histogram::bucketFor($duration);
                $histogram[$bucket] = ($histogram[$bucket] ?? 0) + 1;
                $sum += $duration;
            }

            return ['sum' => $sum, 'histogram' => $histogram];
        }

        $shift = (int) round(log($slowdown, Histogram::GROWTH));
        $missing = $count;

        foreach ($this->shares as $bucket => $share) {
            $amount = min($missing, (int) floor($count * $share + $this->random->fraction()));

            if ($amount > 0) {
                $histogram[$bucket + $shift] = $amount;
                $missing -= $amount;
            }
        }

        if ($missing > 0) {
            $usualBucket = Histogram::bucketFor((int) round($this->one() * $slowdown));
            $histogram[$usualBucket] = ($histogram[$usualBucket] ?? 0) + $missing;
        }

        foreach ($histogram as $bucket => $amount) {
            $sum += $amount * (int) Histogram::percentile([$bucket => 1], 50);
        }

        return ['sum' => $sum, 'histogram' => $histogram];
    }
}
