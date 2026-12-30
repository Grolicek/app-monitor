<?php

declare(strict_types=1);

namespace App\Modules\Ingest\Recording;

use App\Core\Enums\ChangedPart;
use App\Core\Events\EnvironmentChanged;
use App\Models\Environment;
use App\Modules\Ingest\Reading\Fields;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Saves the sizes of the queues and the signs of life of their workers.
 */
final readonly class QueueRecorder
{
    private const string UPSERT = <<<'SQL'
        with report as (
            select * from json_to_recordset(cast(:queues as json)) as queue(
                connection text, name text, waiting integer, delayed integer, reserved integer, oldest_due_seconds integer,
                measured_at timestamptz, last_heartbeat_at timestamptz
            )
        ),
        saved as (
            insert into queues (environment_id, connection, name, waiting, delayed, reserved, oldest_due_seconds, measured_at, last_heartbeat_at, created_at, updated_at)
            select cast(:environment as bigint), connection, name, waiting, delayed, reserved, oldest_due_seconds, measured_at, last_heartbeat_at, now(), now()
            from report
            order by connection, name
            on conflict (environment_id, connection, name) do update set
                waiting = case when excluded.measured_at >= coalesce(queues.measured_at, '-infinity') then excluded.waiting else queues.waiting end,
                delayed = case when excluded.measured_at >= coalesce(queues.measured_at, '-infinity') then excluded.delayed else queues.delayed end,
                reserved = case when excluded.measured_at >= coalesce(queues.measured_at, '-infinity') then excluded.reserved else queues.reserved end,
                oldest_due_seconds = case when excluded.measured_at >= coalesce(queues.measured_at, '-infinity') then excluded.oldest_due_seconds else queues.oldest_due_seconds end,
                measured_at = greatest(queues.measured_at, excluded.measured_at),
                last_heartbeat_at = greatest(queues.last_heartbeat_at, excluded.last_heartbeat_at),
                updated_at = now()
            returning id, connection, name
        )
        insert into queue_samples (queue_id, waiting, oldest_due_seconds, measured_at)
        select saved.id, report.waiting, report.oldest_due_seconds, cast(report.measured_at as timestamptz(0))
        from report
        join saved using (connection, name)
        where report.measured_at is not null and not exists (
            select 1 from queue_samples
            where queue_id = saved.id and measured_at = cast(report.measured_at as timestamptz(0))
        )
        SQL;

    public function __construct(private Dispatcher $events) {}

    public function record(Environment $environment, Fields $report): int
    {
        if (! $report->has('queues') && ! $report->has('heartbeats')) {
            throw ValidationException::withMessages(['queues' => 'The queues field is required.']);
        }

        $measuredAt = $report->has('measuredAt') ? $report->pastMoment('measuredAt') : CarbonImmutable::now('UTC');

        if ($measuredAt === null) {
            throw ValidationException::withMessages(['measuredAt' => 'The measuredAt field must be a date and time.']);
        }

        $queues = $this->withinCeiling($environment, $this->merge($report, $measuredAt->startOfSecond()));

        if ($queues === []) {
            return 0;
        }

        DB::affectingStatement(self::UPSERT, [
            'environment' => $environment->id,
            'queues' => json_encode(array_values($queues), JSON_THROW_ON_ERROR),
        ]);
        $this->events->dispatch(new EnvironmentChanged($environment->id, ChangedPart::Queues));

        return count($queues);
    }

    /**
     * @return array<string, array<string, int|string|null>>
     */
    private function merge(Fields $report, CarbonImmutable $measuredAt): array
    {
        $queues = [];

        foreach (array_slice($report->list('queues'), 0, Ceiling::Queues->value) as $entry) {
            $queue = Fields::from($entry);
            $key = $this->addQueue($queues, $queue);

            if ($key !== null) {
                $queues[$key]['waiting'] = $queue->integer('waiting') ?? 0;
                $queues[$key]['delayed'] = $queue->integer('delayed') ?? 0;
                $queues[$key]['reserved'] = $queue->integer('reserved') ?? 0;
                $queues[$key]['oldest_due_seconds'] = $queue->integer('oldestDueSeconds') ?? 0;
                $queues[$key]['measured_at'] = $measuredAt->toIso8601String();
            }
        }

        foreach (array_slice($report->list('heartbeats'), 0, Ceiling::Queues->value) as $entry) {
            $heartbeat = Fields::from($entry);
            $at = $heartbeat->pastMoment('at');
            $key = $at === null ? null : $this->addQueue($queues, $heartbeat);

            if ($key !== null) {
                $queues[$key]['last_heartbeat_at'] = $at->toIso8601String();
            }
        }

        return $queues;
    }

    /**
     * @param  array<string, array<string, int|string|null>>  $queues
     */
    private function addQueue(array &$queues, Fields $queue): ?string
    {
        $connection = $queue->text('connection');
        $name = $queue->text('name');

        if ($connection === null || $name === null) {
            return null;
        }

        $key = "{$connection}\0{$name}";
        $queues[$key] ??= [
            'connection' => $connection,
            'name' => $name,
            'waiting' => 0,
            'delayed' => 0,
            'reserved' => 0,
            'oldest_due_seconds' => 0,
            'measured_at' => null,
            'last_heartbeat_at' => null,
        ];

        return $key;
    }

    /**
     * @param  array<string, array<string, int|string|null>>  $queues
     * @return array<string, array<string, int|string|null>>
     */
    private function withinCeiling(Environment $environment, array $queues): array
    {
        $known = $environment->queues()
            ->toBase()
            ->get(['connection', 'name'])
            ->mapWithKeys(static fn (object $queue): array => ["{$queue->connection}\0{$queue->name}" => true])
            ->all();
        $new = array_diff_key($queues, $known);
        $free = max(0, Ceiling::Queues->value - count($known));

        return array_intersect_key($queues, $known) + array_slice($new, 0, $free, true);
    }
}
