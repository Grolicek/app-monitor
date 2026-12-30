<?php

declare(strict_types=1);

namespace App\Modules\Ingest\Storage;

use App\Core\Contracts\EventStore;
use App\Core\Data\IncomingEvent;
use App\Core\Enums\EventType;
use App\Models\Environment;
use App\Models\Event;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class PostgresEventStore implements EventStore
{
    private const int PRUNE_BATCH = 5000;

    private const int EVENTS_PER_STATEMENT = 500;

    private const string INSERT_EVENTS = <<<'SQL'
        insert into events (environment_id, type, group_hash, name, status, status_code, duration_us, trace_id, host, release, payload, occurred_at)
        select cast(:environment as bigint), type, group_hash, name, status, status_code, duration_us, trace_id, host, release, payload, occurred_at
        from json_to_recordset(cast(:events as json)) as event(
            type text, group_hash text, name text, status text, status_code smallint, duration_us bigint,
            trace_id text, host text, release text, payload jsonb, occurred_at timestamptz
        )
        SQL;

    private const string ADD_TO_BUCKETS = <<<'SQL'
        insert into metric_buckets (environment_id, type, group_hash, name, resolution, starts_at, count, failures, duration_sum_us, histogram)
        select cast(:environment as bigint), type, group_hash, name, resolution, to_timestamp(starts_at), count, failures, duration_sum_us, histogram
        from json_to_recordset(cast(:buckets as json)) as bucket(
            type text, group_hash text, name text, resolution text, starts_at bigint, count integer, failures integer,
            duration_sum_us bigint, histogram jsonb
        )
        on conflict (environment_id, resolution, type, group_hash, starts_at) do update set
            name = excluded.name,
            count = least(cast(metric_buckets.count as bigint) + excluded.count, 2147483647),
            failures = least(cast(metric_buckets.failures as bigint) + excluded.failures, 2147483647),
            duration_sum_us = least(cast(metric_buckets.duration_sum_us as numeric) + excluded.duration_sum_us, 9223372036854775807),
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

    /**
     * The events leave memory in portions. The buckets follow at the end, because other batches wait for their rows.
     */
    public function append(Environment $environment, iterable $events): int
    {
        return DB::transaction(function () use ($environment, $events): int {
            $metrics = new MetricBatch;
            $rows = [];
            $stored = 0;

            foreach ($events as $event) {
                $groupHash = GroupHash::of($event->groupKey);
                $metrics->add($event, $groupHash);
                $rows[] = $this->row($event, $groupHash);
                $stored++;

                if (count($rows) >= self::EVENTS_PER_STATEMENT) {
                    $this->insert($environment, $rows);
                    $rows = [];
                }

                if ($metrics->isFull()) {
                    $this->addToBuckets($environment, $metrics);
                }
            }

            $this->insert($environment, $rows);
            $this->addToBuckets($environment, $metrics);

            return $stored;
        });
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
     * @return array<string, mixed>
     */
    private function row(IncomingEvent $event, string $groupHash): array
    {
        return [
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

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function insert(Environment $environment, array $rows): void
    {
        if ($rows !== []) {
            DB::affectingStatement(self::INSERT_EVENTS, ['environment' => $environment->id, 'events' => $this->encode($rows)]);
        }
    }

    private function addToBuckets(Environment $environment, MetricBatch $metrics): void
    {
        $rows = $metrics->takeRows();

        if ($rows !== []) {
            DB::affectingStatement(self::ADD_TO_BUCKETS, ['environment' => $environment->id, 'buckets' => $this->encode($rows)]);
        }
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function encode(array $rows): string
    {
        return json_encode($rows, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }
}
