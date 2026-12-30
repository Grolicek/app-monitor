<?php

declare(strict_types=1);

namespace App\Modules\Ingest\Storage;

use App\Core\Contracts\EventStore;
use App\Core\Enums\EventType;
use App\Models\Environment;
use App\Models\Event;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class PostgresEventStore implements EventStore
{
    private const int PRUNE_BATCH = 5000;

    /**
     * One statement stores the events and adds them to the metric buckets, so neither can exist without the other.
     */
    private const string APPEND = <<<'SQL'
        with stored as (
            insert into events (environment_id, type, group_hash, name, status, status_code, duration_us, trace_id, host, release, payload, occurred_at)
            select cast(:event_environment as bigint), type, group_hash, name, status, status_code, duration_us, trace_id, host, release, payload, occurred_at
            from json_to_recordset(cast(:events as json)) as event(
                type text, group_hash text, name text, status text, status_code smallint, duration_us bigint,
                trace_id text, host text, release text, payload jsonb, occurred_at timestamptz
            )
        )
        insert into metric_buckets (environment_id, type, group_hash, name, resolution, starts_at, count, failures, duration_sum_us, histogram)
        select cast(:metric_environment as bigint), type, group_hash, name, resolution, to_timestamp(starts_at), count, failures, duration_sum_us, histogram
        from json_to_recordset(cast(:buckets as json)) as bucket(
            type text, group_hash text, name text, resolution text, starts_at bigint, count integer, failures integer,
            duration_sum_us bigint, histogram jsonb
        )
        on conflict (environment_id, resolution, type, group_hash, starts_at) do update set
            name = excluded.name,
            count = metric_buckets.count + excluded.count,
            failures = metric_buckets.failures + excluded.failures,
            duration_sum_us = metric_buckets.duration_sum_us + excluded.duration_sum_us,
            histogram = (
                select coalesce(jsonb_object_agg(slot, amount), '{}')
                from (
                    select key as slot, sum(value::bigint) as amount
                    from (
                        select * from jsonb_each_text(metric_buckets.histogram)
                        union all
                        select * from jsonb_each_text(excluded.histogram)
                    ) as slots
                    group by key
                ) as merged
            )
        SQL;

    public function append(Environment $environment, iterable $events): int
    {
        $metrics = new MetricBatch;
        $rows = [];

        foreach ($events as $event) {
            $groupHash = GroupHash::of($event->groupKey);
            $metrics->add($event, $groupHash);

            $rows[] = [
                'type' => $event->type->value,
                'group_hash' => $groupHash,
                'name' => $event->name,
                'status' => $event->status,
                'status_code' => $event->statusCode,
                'duration_us' => $event->durationMicroseconds,
                'trace_id' => $event->traceId,
                'host' => $event->host,
                'release' => $event->release,
                'payload' => (object) $event->payload,
                'occurred_at' => $event->occurredAt->format('Y-m-d\TH:i:s.uP'),
            ];
        }

        if ($rows === []) {
            return 0;
        }

        DB::affectingStatement(self::APPEND, [
            'event_environment' => $environment->id,
            'metric_environment' => $environment->id,
            'events' => $this->encode($rows),
            'buckets' => $this->encode($metrics->rows()),
        ]);

        return count($rows);
    }

    public function latest(
        Environment $environment,
        ?EventType $type = null,
        ?string $groupHash = null,
        ?int $beforeId = null,
        int $limit = 50,
    ): array {
        return Event::query()
            ->where('environment_id', $environment->id)
            ->when($type !== null, static fn ($query) => $query->where('type', $type))
            ->when($groupHash !== null, static fn ($query) => $query->where('group_hash', $groupHash))
            ->when($beforeId !== null, static fn ($query) => $query->where('id', '<', $beforeId))
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->values()
            ->all();
    }

    public function prune(CarbonImmutable $before): int
    {
        return BatchedDelete::from('events', 'occurred_at < ?', [$before->toIso8601String()], self::PRUNE_BATCH);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function encode(array $rows): string
    {
        return json_encode($rows, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }
}
