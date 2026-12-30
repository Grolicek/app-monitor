<?php

declare(strict_types=1);

namespace App\Http\Api\Queries;

use App\Core\Enums\EventType;
use App\Core\Enums\ServiceStatus;
use App\Http\Api\Support\Format;
use App\Models\Environment;
use App\Models\Queue;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class QueuesQuery
{
    private const int SAMPLE_HOURS = 24;

    /** @return list<array<string, mixed>> */
    public function read(Environment $environment): array
    {
        $queues = $environment->queues()->orderBy('connection')->orderBy('name')->get();
        $samples = $this->samples($queues->modelKeys());
        $failures = $this->failures($environment);

        return array_values($queues->map(fn (Queue $queue): array => [
            'id' => $queue->id,
            'connection' => $queue->connection,
            'name' => $queue->name,
            'status' => $this->status($queue, $environment)->value,
            'waiting' => $queue->waiting,
            'delayed' => $queue->delayed,
            'reserved' => $queue->reserved,
            'oldestDueSeconds' => $queue->oldest_due_seconds,
            'failuresLastHour' => $failures["{$queue->connection}|{$queue->name}"] ?? 0,
            'measuredAt' => Format::time($queue->measured_at),
            'samples' => $samples[$queue->id] ?? [],
        ])->all());
    }

    private function status(Queue $queue, Environment $environment): ServiceStatus
    {
        $silentSince = CarbonImmutable::now()->subMinutes((int) $environment->limit('silence_minutes'));

        return match (true) {
            $queue->measured_at === null => ServiceStatus::Unknown,
            $queue->oldest_due_seconds >= $environment->limit('queue_critical_seconds') => ServiceStatus::Critical,
            $queue->oldest_due_seconds >= $environment->limit('queue_warning_seconds') => ServiceStatus::Warning,
            $queue->measured_at->isBefore($silentSince) => ServiceStatus::Silent,
            default => ServiceStatus::Ok,
        };
    }

    /**
     * The highest value of every ten minutes, so a short peak stays visible.
     *
     * @param  list<int>  $queueIds
     * @return array<int, list<array{measuredAt: string|null, waiting: int}>>
     */
    private function samples(array $queueIds): array
    {
        $rows = DB::table('queue_samples')
            ->whereIn('queue_id', $queueIds)
            ->where('measured_at', '>=', CarbonImmutable::now()->subHours(self::SAMPLE_HOURS))
            ->selectRaw("queue_id, date_bin('10 minutes', measured_at, 'epoch') as slot, max(waiting) as waiting")
            ->groupBy('queue_id', 'slot')
            ->orderBy('queue_id')
            ->orderBy('slot')
            ->get();
        $samples = [];

        foreach ($rows as $row) {
            $samples[(int) $row->queue_id][] = [
                'measuredAt' => Format::time(CarbonImmutable::parse($row->slot)),
                'waiting' => (int) $row->waiting,
            ];
        }

        return $samples;
    }

    /** @return array<string, int> */
    private function failures(Environment $environment): array
    {
        return DB::table('events')
            ->where('environment_id', $environment->id)
            ->where('type', EventType::JobAttempt->value)
            ->where('status', 'failed')
            ->where('occurred_at', '>', CarbonImmutable::now()->subHour())
            ->selectRaw("concat(payload->>'connection', '|', payload->>'queue') as queue, count(*) as failures")
            ->groupBy('queue')
            ->pluck('failures', 'queue')
            ->map(fn (mixed $count): int => (int) $count)
            ->all();
    }
}
