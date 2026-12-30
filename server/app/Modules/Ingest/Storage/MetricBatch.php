<?php

declare(strict_types=1);

namespace App\Modules\Ingest\Storage;

use App\Core\Data\IncomingEvent;
use App\Core\Enums\EventType;
use App\Core\Metrics\Histogram;

/**
 * Adds up the events of one batch into minute and hour buckets, for every group and for the total of a type.
 */
final class MetricBatch
{
    private const array RESOLUTIONS = ['hour' => 3600, 'minute' => 60];

    private const int MAXIMUM_GROUPS = 2000;

    private const int MAXIMUM_BUCKETS = 5000;

    /** @var array<string, array{resolution: string, type: string, group_hash: string, name: string, starts_at: int, count: int, failures: int, duration_sum_us: int, histogram: array<int, int>}> */
    private array $buckets = [];

    /** @var array<string, true> */
    private array $groups = [];

    public function add(IncomingEvent $event, string $groupHash): void
    {
        $failures = $this->isFailure($event) ? 1 : 0;
        $duration = $event->durationMicroseconds;
        $slot = $duration === null ? null : Histogram::bucketFor($duration);
        $isKnownGroup = isset($this->groups[$groupHash]);

        if (! $isKnownGroup && count($this->groups) < self::MAXIMUM_GROUPS) {
            $this->groups[$groupHash] = true;
            $isKnownGroup = true;
        }

        foreach (self::RESOLUTIONS as $resolution => $seconds) {
            $epoch = $event->occurredAt->getTimestamp();
            $startsAt = $epoch - $epoch % $seconds;

            $this->count($resolution, $event->type->value, '', '', $startsAt, $failures, $duration, $slot);

            if ($isKnownGroup) {
                $this->count($resolution, $event->type->value, $groupHash, $event->name, $startsAt, $failures, $duration, $slot);
            }
        }
    }

    public function isFull(): bool
    {
        return count($this->buckets) >= self::MAXIMUM_BUCKETS;
    }

    /**
     * Hand over the buckets and start again. Rows have one fixed order, so two batches that touch the same
     * buckets lock them in the same order.
     *
     * @return list<array<string, mixed>>
     */
    public function takeRows(): array
    {
        ksort($this->buckets, SORT_STRING);
        $rows = [];

        foreach ($this->buckets as $bucket) {
            $rows[] = [...$bucket, 'histogram' => (object) $bucket['histogram']];
        }

        $this->buckets = [];

        return $rows;
    }

    private function count(
        string $resolution,
        string $type,
        string $groupHash,
        string $name,
        int $startsAt,
        int $failures,
        ?int $duration,
        ?int $slot,
    ): void {
        $key = "{$resolution}|{$type}|{$groupHash}|{$startsAt}";

        $this->buckets[$key] ??= [
            'resolution' => $resolution,
            'type' => $type,
            'group_hash' => $groupHash,
            'name' => $name,
            'starts_at' => $startsAt,
            'count' => 0,
            'failures' => 0,
            'duration_sum_us' => 0,
            'histogram' => [],
        ];

        $this->buckets[$key]['count']++;
        $this->buckets[$key]['failures'] += $failures;

        if ($duration !== null) {
            $this->buckets[$key]['duration_sum_us'] += $duration;
            $this->buckets[$key]['histogram'][$slot] = ($this->buckets[$key]['histogram'][$slot] ?? 0) + 1;
        }
    }

    private function isFailure(IncomingEvent $event): bool
    {
        return match ($event->type) {
            EventType::Request, EventType::OutgoingRequest => $event->statusCode >= 500,
            EventType::JobAttempt, EventType::ScheduledTask, EventType::Command => $event->status === 'failed',
            EventType::Custom => $event->status === 'failed' || $event->statusCode >= 500,
            default => false,
        };
    }
}
