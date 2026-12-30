<?php

declare(strict_types=1);

namespace App\Console\Demo;

use App\Core\Enums\EventType;
use App\Models\Environment;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Draws 48 hours of minute buckets and 30 days of hour buckets with a day, a night and a quieter weekend.
 */
final class TrafficWriter
{
    private const int DAYS = 30;

    private const int DETAILED_MINUTES = 2880;

    private const int ROWS_PER_INSERT = 4000;

    private const float NIGHT = 0.14;

    private const float WEEKEND = 0.55;

    /** @var list<string> */
    private array $rows = [];

    public function __construct(private readonly DemoRandom $random) {}

    /** @param  list<DemoGroup>  $groups */
    public function write(Environment $environment, array $groups, CarbonImmutable $now): void
    {
        $currentMinute = intdiv($now->getTimestamp(), 60);
        $firstDetailedHour = intdiv($currentMinute - self::DETAILED_MINUTES, 60);
        $firstHour = $firstDetailedHour - (self::DAYS - 2) * 24;
        $rhythm = $this->rhythm($firstHour, intdiv($currentMinute, 60));
        $totals = [];

        foreach ($groups as $group) {
            $shape = $group->usualMilliseconds > 0 ? new DurationShape($this->random, $group->usualMilliseconds) : null;

            for ($hour = $firstHour; $hour < $firstDetailedHour; $hour++) {
                $slot = $this->draw($group, $shape, $hour * 60, 60, $rhythm[$hour], $currentMinute);
                $this->keep($environment, $group, 'hour', $hour * 3600, $slot, $totals);
            }

            for ($hour = $firstDetailedHour; $hour <= intdiv($currentMinute, 60); $hour++) {
                $sum = null;

                for ($minute = $hour * 60; $minute < min(($hour + 1) * 60, $currentMinute + 1); $minute++) {
                    $slot = $this->draw($group, $shape, $minute, 1, $rhythm[$hour], $currentMinute);

                    if ($slot !== null) {
                        $this->keep($environment, $group, 'minute', $minute * 60, $slot, $totals);
                        $sum = $this->add($sum, $slot);
                    }
                }

                $this->keep($environment, $group, 'hour', $hour * 3600, $sum, $totals);
            }
        }

        foreach ($totals as $key => $slot) {
            [$type, $resolution, $startsAt] = explode('|', $key);
            $this->append($environment, $type, '', '', $resolution, (int) $startsAt, $slot);
        }

        $this->flush();
    }

    /** @return array<int, float> Share of the busiest time by hour. */
    private function rhythm(int $firstHour, int $lastHour): array
    {
        $rhythm = [];

        for ($hour = $firstHour; $hour <= $lastHour; $hour++) {
            $hourOfDay = $hour % 24;
            $isWeekend = in_array((intdiv($hour, 24) + 4) % 7, [0, 6], true);
            $day = exp(-(($hourOfDay - 10.5) ** 2) / 14) * 0.95 + exp(-(($hourOfDay - 18) ** 2) / 10) * 0.75;
            $rhythm[$hour] = (self::NIGHT + $day) * ($isWeekend ? self::WEEKEND : 1) * (0.92 + 0.16 * $this->random->fraction());
        }

        return $rhythm;
    }

    /** @return array{count: int, failures: int, sum: int, histogram: array<int, int>}|null */
    private function draw(DemoGroup $group, ?DurationShape $shape, int $minute, int $length, float $rhythm, int $currentMinute): ?array
    {
        $minutesAgo = $currentMinute - $minute;
        $isOutsideLifetime = $group->lifetime !== null
            && ($minutesAgo > $group->lifetime['fromMinutes'] || $minutesAgo + $length <= $group->lifetime['toMinutes']);

        if ($isOutsideLifetime) {
            return null;
        }

        $count = $group->everyMinutes === null
            ? $this->random->poisson($group->perMinute * $length * ($group->type === EventType::Exception ? 1 : $rhythm))
            : $this->occasions($minute, $length, $group->everyMinutes);

        if ($count === 0) {
            return null;
        }

        $isIncident = $group->incident !== null
            && $minutesAgo <= $group->incident['fromMinutes'] && $minutesAgo >= $group->incident['toMinutes'];
        $failurePercent = $isIncident ? $group->incident['failurePercent'] : $group->failurePercent;
        $durations = $shape?->many($count, $isIncident ? $group->incident['slowdown'] ?? 1.0 : 1.0) ?? ['sum' => 0, 'histogram' => []];

        return ['count' => $count, 'failures' => min($count, $this->random->poisson($count * $failurePercent / 100)), ...$durations];
    }

    private function occasions(int $minute, int $length, int $everyMinutes): int
    {
        return intdiv($minute + $length - 1, $everyMinutes) - intdiv($minute - 1, $everyMinutes);
    }

    /**
     * @param  array{count: int, failures: int, sum: int, histogram: array<int, int>}|null  $slot
     * @param  array<string, array{count: int, failures: int, sum: int, histogram: array<int, int>}>  $totals
     */
    private function keep(Environment $environment, DemoGroup $group, string $resolution, int $startsAt, ?array $slot, array &$totals): void
    {
        if ($slot === null) {
            return;
        }

        $this->append($environment, $group->type->value, $group->hash(), $group->name, $resolution, $startsAt, $slot);
        $key = "{$group->type->value}|{$resolution}|{$startsAt}";
        $totals[$key] = $this->add($totals[$key] ?? null, $slot);
    }

    /**
     * @param  array{count: int, failures: int, sum: int, histogram: array<int, int>}|null  $total
     * @param  array{count: int, failures: int, sum: int, histogram: array<int, int>}  $slot
     * @return array{count: int, failures: int, sum: int, histogram: array<int, int>}
     */
    private function add(?array $total, array $slot): array
    {
        if ($total === null) {
            return $slot;
        }

        $total['count'] += $slot['count'];
        $total['failures'] += $slot['failures'];
        $total['sum'] += $slot['sum'];

        foreach ($slot['histogram'] as $bucket => $amount) {
            $total['histogram'][$bucket] = ($total['histogram'][$bucket] ?? 0) + $amount;
        }

        return $total;
    }

    /** @param  array{count: int, failures: int, sum: int, histogram: array<int, int>}  $slot */
    private function append(
        Environment $environment,
        string $type,
        string $hash,
        string $name,
        string $resolution,
        int $startsAt,
        array $slot,
    ): void {
        $this->rows[] = (string) json_encode([
            'environment_id' => $environment->id,
            'type' => $type,
            'group_hash' => $hash,
            'name' => $name,
            'resolution' => $resolution,
            'starts_at' => $startsAt,
            'count' => $slot['count'],
            'failures' => $slot['failures'],
            'duration_sum_us' => $slot['sum'],
            'histogram' => (object) $slot['histogram'],
        ], JSON_UNESCAPED_SLASHES);

        if (count($this->rows) >= self::ROWS_PER_INSERT) {
            $this->flush();
        }
    }

    private function flush(): void
    {
        if ($this->rows === []) {
            return;
        }

        DB::insert(
            'insert into metric_buckets (environment_id, type, group_hash, name, resolution, starts_at, count, failures, duration_sum_us, histogram)
            select environment_id, type, group_hash, name, resolution, to_timestamp(starts_at), count, failures, duration_sum_us, histogram
            from json_to_recordset(cast(? as json)) as bucket(environment_id bigint, type text, group_hash text, name text, resolution text,
                starts_at bigint, count integer, failures integer, duration_sum_us bigint, histogram jsonb)',
            ['['.implode(',', $this->rows).']'],
        );
        $this->rows = [];
    }
}
