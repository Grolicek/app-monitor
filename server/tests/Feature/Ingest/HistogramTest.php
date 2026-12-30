<?php

declare(strict_types=1);

use App\Core\Metrics\Histogram;

it('estimates percentiles close to the exact value', function (float $percent): void {
    mt_srand(42);
    $durations = [];
    $histogram = [];

    for ($i = 0; $i < 5000; $i++) {
        $durations[] = $duration = (int) (1000 * exp(mt_rand(0, 900) / 100));
        $bucket = Histogram::bucketFor($duration);
        $histogram[$bucket] = ($histogram[$bucket] ?? 0) + 1;
    }

    sort($durations);
    $exact = $durations[(int) ceil(5000 * $percent / 100) - 1];

    expect(Histogram::percentile($histogram, $percent))->toEqualWithDelta($exact, $exact * 0.051);
})->with([50.0, 90.0, 95.0, 99.0, 100.0]);

it('has no percentile without measurements', function (): void {
    expect(Histogram::percentile([], 95))->toBeNull()->and(Histogram::percentile([5 => 0], 95))->toBeNull();
});

it('reads string keys as they come from the database in any order', function (): void {
    expect(Histogram::percentile(['100' => 1, '9' => 99], 50))->toBe(Histogram::percentile([9 => 1], 50))
        ->and(Histogram::percentile(['100' => 1, '9' => 99], 100))->toBe(Histogram::percentile([100 => 1], 50));
});

it('merges histograms', function (): void {
    expect(Histogram::merge(['3' => 1, '5' => 2], [5 => 4], []))->toBe([3 => 1, 5 => 6])
        ->and(Histogram::merge())->toBe([]);
});

it('keeps extreme durations within the known buckets', function (): void {
    expect(Histogram::bucketFor(-5))->toBe(0)
        ->and(Histogram::bucketFor(0))->toBe(0)
        ->and(Histogram::bucketFor(PHP_INT_MAX))->toBe(Histogram::bucketFor(Histogram::MAXIMUM_MICROSECONDS));
});
