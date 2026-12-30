<?php

declare(strict_types=1);

namespace App\Http\Api\Queries;

use App\Core\Enums\EventType;
use App\Core\Metrics\Histogram;
use App\Http\Api\Support\Format;
use App\Models\Environment;
use App\Models\Release;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class MetricSeriesQuery
{
    private const float PERCENTILE = 95.0;

    private const int SHOWN_RELEASES = 100;

    /** @return array<string, mixed> */
    public function read(Environment $environment, EventType $type, MetricRange $range, string $groupHash = ''): array
    {
        $start = $range->startsAt()->getTimestamp();
        $slots = $this->slots($environment, $type, $range, $groupHash, $start);
        $points = [];

        for ($index = 0; $index < $range->slots(); $index++) {
            $points[] = [
                'startsAt' => Format::time(CarbonImmutable::createFromTimestampUTC($start + $index * $range->slotSeconds())),
                ...$this->values($slots[$index] ?? null),
            ];
        }

        return [
            'resolutionSeconds' => $range->slotSeconds(),
            'points' => $points,
            'totals' => $this->values($this->total($slots)),
            'releases' => $this->releases($environment, $start),
        ];
    }

    /** @return list<array{version: string, deployedAt: string|null}> */
    private function releases(Environment $environment, int $start): array
    {
        $releases = $environment->releases()
            ->where('deployed_at', '>=', CarbonImmutable::createFromTimestampUTC($start))
            ->orderByDesc('deployed_at')
            ->orderByDesc('id')
            ->limit(self::SHOWN_RELEASES)
            ->get(['id', 'version', 'deployed_at']);

        return array_values($releases->reverse()->map(fn (Release $release): array => [
            'version' => $release->version,
            'deployedAt' => Format::time($release->deployed_at),
        ])->all());
    }

    /** @return array<int, array{count: int, failures: int, sum: int, histograms: list<array<int|string, int>>}> */
    private function slots(Environment $environment, EventType $type, MetricRange $range, string $groupHash, int $start): array
    {
        $rows = DB::table('metric_buckets')
            ->where('environment_id', $environment->id)
            ->where('resolution', $range->seriesResolution())
            ->where('type', $type->value)
            ->where('group_hash', $groupHash)
            ->where('starts_at', '>=', CarbonImmutable::createFromTimestampUTC($start))
            ->selectRaw('extract(epoch from starts_at)::bigint as started, count, failures, duration_sum_us, histogram')
            ->get();

        $slots = [];

        foreach ($rows as $row) {
            $index = intdiv((int) $row->started - $start, $range->slotSeconds());
            $slots[$index] ??= ['count' => 0, 'failures' => 0, 'sum' => 0, 'histograms' => []];
            $slots[$index]['count'] += (int) $row->count;
            $slots[$index]['failures'] += (int) $row->failures;
            $slots[$index]['sum'] += (int) $row->duration_sum_us;
            $slots[$index]['histograms'][] = json_decode($row->histogram, true);
        }

        return array_map(
            fn (array $slot): array => [...$slot, 'histograms' => [Histogram::merge(...$slot['histograms'])]],
            $slots,
        );
    }

    /**
     * @param  array<int, array{count: int, failures: int, sum: int, histograms: list<array<int|string, int>>}>  $slots
     * @return array{count: int, failures: int, sum: int, histograms: list<array<int|string, int>>}
     */
    private function total(array $slots): array
    {
        return [
            'count' => array_sum(array_column($slots, 'count')),
            'failures' => array_sum(array_column($slots, 'failures')),
            'sum' => array_sum(array_column($slots, 'sum')),
            'histograms' => array_merge(...array_column($slots, 'histograms')),
        ];
    }

    /**
     * @param  array{count: int, failures: int, sum: int, histograms: list<array<int|string, int>>}|null  $slot
     * @return array<string, int|float|null>
     */
    private function values(?array $slot): array
    {
        if ($slot === null) {
            return ['count' => 0, 'failures' => 0, 'averageMs' => null, 'p95' => null];
        }

        $histogram = Histogram::merge(...$slot['histograms']);
        $measured = array_sum($histogram);

        return [
            'count' => $slot['count'],
            'failures' => $slot['failures'],
            'averageMs' => Format::average($slot['sum'], $measured),
            'p95' => Format::milliseconds(Histogram::percentile($histogram, self::PERCENTILE)),
        ];
    }
}
