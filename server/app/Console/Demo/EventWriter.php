<?php

declare(strict_types=1);

namespace App\Console\Demo;

use App\Core\Enums\EventType;
use App\Models\Environment;
use App\Models\Event;
use Carbon\CarbonImmutable;

/**
 * Writes recent raw events, so the pages of events, traces and problems have something to open.
 */
final class EventWriter
{
    private const int RECENT_MINUTES = 360;

    private const int EVENTS_PER_EXCEPTION = 40;

    private const int ROWS_PER_INSERT = 500;

    /** @var list<array<string, mixed>> */
    private array $rows = [];

    public function __construct(private readonly DemoRandom $random) {}

    /**
     * @param  list<DemoGroup>  $groups
     * @param  non-empty-list<string>  $hosts
     */
    public function write(Environment $environment, array $groups, array $hosts, CarbonImmutable $now, int $traces): void
    {
        $this->rows = [];
        $byName = [];
        $weighted = [];

        foreach ($groups as $group) {
            $byName[$group->name] = $group;

            if ($group->perMinute > 0 && $group->type !== EventType::Exception) {
                array_push($weighted, ...array_fill(0, max(1, (int) round($group->perMinute * ($environment->is_production ? 4 : 200))), $group));
            }
        }

        for ($index = 0; $index < $traces && $weighted !== []; $index++) {
            $moment = $now->subSeconds($this->random->between(5, self::RECENT_MINUTES * 60));
            $this->add($environment, $this->random->pick($weighted), $moment, $hosts, $this->random->hexadecimal(32));
        }

        foreach ($groups as $group) {
            if ($group->type === EventType::ScheduledTask) {
                $this->addRuns($environment, $group, $now, $hosts);
            }
        }

        foreach (DemoTraces::all() as $exception) {
            $exceptionGroup = $byName[$exception['title']] ?? null;
            $source = $byName[$exception['originName']] ?? null;

            if ($exceptionGroup !== null) {
                $this->addExceptions($environment, $exceptionGroup, $source, $exception, $now, $hosts);
            }
        }

        usort($this->rows, fn (array $first, array $second): int => $first['occurred_at'] <=> $second['occurred_at']);

        foreach (array_chunk($this->rows, self::ROWS_PER_INSERT) as $chunk) {
            Event::query()->insert($chunk);
        }
    }

    /** @param  non-empty-list<string>  $hosts */
    private function addRuns(Environment $environment, DemoGroup $task, CarbonImmutable $now, array $hosts): void
    {
        $interval = (int) $task->everyMinutes * 60;
        $lastRun = intdiv($now->getTimestamp(), $interval) * $interval;

        for ($run = 0; $run < 6; $run++) {
            $moment = CarbonImmutable::createFromTimestampUTC($lastRun - $run * $interval)->addSeconds(1);
            $this->add($environment, $task, $moment, $hosts, $this->random->hexadecimal(32));
        }
    }

    /**
     * @param  array<string, mixed>  $exception
     * @param  non-empty-list<string>  $hosts
     */
    private function addExceptions(
        Environment $environment,
        DemoGroup $group,
        ?DemoGroup $source,
        array $exception,
        CarbonImmutable $now,
        array $hosts,
    ): void {
        $newest = (int) $group->lifetime['toMinutes'] * 60 + 20;
        $oldest = min((int) $group->lifetime['fromMinutes'], 3 * 1440) * 60;

        for ($index = 0; $index < self::EVENTS_PER_EXCEPTION; $index++) {
            $moment = $now->subSeconds($index === 0 ? $newest : $this->random->between($newest, $oldest));
            $traceId = $this->random->hexadecimal(32);

            if ($source !== null) {
                $this->add($environment, $source, $moment, $hosts, $traceId, $exception);
            }

            $this->push($environment, $group, $moment, $hosts, $traceId, [
                'status' => 'unhandled',
                'payload' => $exception['payload'],
            ]);
        }
    }

    /**
     * @param  non-empty-list<string>  $hosts
     * @param  array<string, mixed>|null  $failure
     */
    private function add(
        Environment $environment,
        DemoGroup $group,
        CarbonImmutable $moment,
        array $hosts,
        string $traceId,
        ?array $failure = null,
    ): void {
        $duration = (int) round($group->usualMilliseconds * 1000 * exp(0.45 * $this->random->normal()));
        $message = $failure === null ? [] : ['message' => $failure['payload']['message']];

        $this->push($environment, $group, $moment, $hosts, $traceId, match ($group->type) {
            EventType::Request => [
                'status_code' => $failure === null ? $this->successCode($group) : 500,
                'duration_us' => $duration,
                'payload' => [...$this->request($group), ...$message],
            ],
            EventType::JobAttempt => [
                'status' => $failure === null ? 'processed' : 'failed',
                'duration_us' => $duration,
                'payload' => [
                    'connection' => 'redis', 'queue' => $group->queue, 'attempt' => $failure === null ? 1 : 3,
                    'queries' => $this->random->between(1, 40), ...$message,
                ],
            ],
            default => [
                'status' => 'processed',
                'duration_us' => $duration,
                'payload' => ['cron' => $group->cron, 'timezone' => 'UTC'],
            ],
        });
    }

    private function successCode(DemoGroup $group): int
    {
        if ($this->random->fraction() < 0.04) {
            return $this->random->pick([404, 422, 302]);
        }

        return str_starts_with($group->name, 'POST') ? 201 : 200;
    }

    /** @return array<string, mixed> */
    private function request(DemoGroup $group): array
    {
        [$method, $path] = explode(' ', $group->name);
        $url = (string) preg_replace_callback('/\{\w+\}|:\w+/', fn (): string => (string) $this->random->between(100, 9999), $path);

        return [
            'method' => $method,
            'url' => "https://app.example.com{$url}",
            'responseBytes' => $this->random->between(400, 60_000),
            'queries' => $this->random->between(1, 24),
            'peakMemoryBytes' => $this->random->between(12, 48) * 1_048_576,
        ];
    }

    /**
     * @param  non-empty-list<string>  $hosts
     * @param  array{status?: string, status_code?: int, duration_us?: int, payload: array<string, mixed>}  $values
     */
    private function push(
        Environment $environment,
        DemoGroup $group,
        CarbonImmutable $moment,
        array $hosts,
        string $traceId,
        array $values,
    ): void {
        $this->rows[] = [
            'environment_id' => $environment->id,
            'type' => $group->type->value,
            'group_hash' => $group->hash(),
            'name' => $group->name,
            'status' => $values['status'] ?? null,
            'status_code' => $values['status_code'] ?? null,
            'duration_us' => $values['duration_us'] ?? null,
            'trace_id' => $traceId,
            'host' => $this->random->pick($hosts),
            'release' => $environment->current_release,
            'payload' => json_encode($values['payload'], JSON_THROW_ON_ERROR),
            'occurred_at' => $moment->format('Y-m-d H:i:s.uP'),
        ];
    }
}
