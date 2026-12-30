<?php

declare(strict_types=1);

namespace Monitor\Laravel;

use Closure;
use Monitor\Laravel\Recording\Recorder;
use Monitor\Laravel\Support\Attributes;
use Monitor\Laravel\Support\Moment;
use Throwable;

final class Monitor
{
    private const int HEARTBEATS_PER_INTERVAL = 3;

    private const int REMEMBERED_SERVICES = 100;

    /** @var array<string, float> */
    private array $heartbeatSentAt = [];

    public function __construct(private readonly Recorder $recorder) {}

    /**
     * Record something of the application, such as a finished import.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function event(string $name, array $attributes = []): void
    {
        $this->record($name, $attributes, []);
    }

    /**
     * Tell that a service is alive. The monitor warns when the next call does not come in time.
     */
    public function heartbeat(string $service, int $everySeconds = 60): void
    {
        if (! $this->recorder->isEnabled) {
            return;
        }

        $now = microtime(true);
        $pause = $everySeconds / self::HEARTBEATS_PER_INTERVAL;

        if (($this->heartbeatSentAt[$service] ?? 0) + $pause > $now) {
            return;
        }

        if (count($this->heartbeatSentAt) >= self::REMEMBERED_SERVICES) {
            $this->heartbeatSentAt = [];
        }

        $this->heartbeatSentAt[$service] = $now;
        $this->recorder->record(array_filter([
            't' => 'monitor-heartbeat',
            'service' => $service,
            'expectedEverySeconds' => max(1, $everySeconds),
            'release' => $this->recorder->release(),
            'sentAt' => Moment::now(),
        ]));
    }

    /**
     * Record how long the callback takes and whether it fails.
     *
     * @template TResult
     *
     * @param  callable(): TResult  $callback
     * @return TResult
     */
    public function measure(string $name, callable $callback): mixed
    {
        $startedAt = hrtime(true);
        $status = 'failed';

        try {
            $result = $callback();
            $status = 'processed';

            return $result;
        } finally {
            $this->record($name, [], [
                'status' => $status,
                'durationMs' => round((hrtime(true) - $startedAt) / 1_000_000, 3),
            ]);
        }
    }

    /**
     * Change a record before it leaves, or return null to drop it.
     *
     * @param  callable(array<string, mixed>): (array<string, mixed>|null|false)  $callback
     */
    public function beforeSend(callable $callback): void
    {
        $this->recorder->beforeSend(Closure::fromCallable($callback));
    }

    /**
     * Leave out route paths, jobs, commands, tasks, events or exception classes. A name may contain a star.
     */
    public function ignore(string ...$names): void
    {
        $this->recorder->ignore(...$names);
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  array<string, mixed>  $fields
     */
    private function record(string $name, array $attributes, array $fields): void
    {
        try {
            if (! $this->recorder->isEnabled || $this->recorder->ignores($name)) {
                return;
            }

            $this->recorder->record(array_filter([
                't' => 'monitor-event',
                'type' => 'custom',
                'name' => $name,
                ...$fields,
                'occurredAt' => Moment::now(),
                'release' => $this->recorder->release(),
                'traceId' => $this->recorder->execution()->traceId(),
                'host' => $this->recorder->server(),
                'attributes' => Attributes::plain($attributes),
            ], static fn (mixed $value): bool => $value !== '' && $value !== []));
        } catch (Throwable) {
            return;
        }
    }
}
