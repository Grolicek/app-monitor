<?php

declare(strict_types=1);

namespace App\Console\Demo;

use App\Core\Enums\EventType;
use App\Modules\Ingest\Storage\GroupHash;

/**
 * One route, job, task or exception with the traffic it gets.
 */
final readonly class DemoGroup
{
    /**
     * @param  float  $perMinute  Events a minute at the busiest time of the day.
     * @param  int|null  $everyMinutes  Fixed rhythm of a scheduled task, which ignores the time of the day.
     * @param  array{failurePercent: float, fromMinutes: int, toMinutes: int, slowdown?: float}|null  $incident
     * @param  array{fromMinutes: int, toMinutes: int}|null  $lifetime  Minutes ago between which the group exists.
     */
    public function __construct(
        public EventType $type,
        public string $key,
        public string $name,
        public float $perMinute = 0,
        public float $usualMilliseconds = 0,
        public float $failurePercent = 0,
        public ?int $everyMinutes = null,
        public ?array $incident = null,
        public ?array $lifetime = null,
        public string $queue = 'default',
        public ?string $cron = null,
    ) {}

    /** @param  array{failurePercent: float, fromMinutes: int, toMinutes: int, slowdown?: float}|null  $incident */
    public static function route(string $method, string $path, float $perMinute, float $milliseconds, float $failurePercent = 0.05, ?array $incident = null): self
    {
        $methods = $method === 'GET' ? 'GET|HEAD' : $method;

        return new self(EventType::Request, "{$methods},,{$path}", "{$method} {$path}", $perMinute, $milliseconds, $failurePercent, incident: $incident);
    }

    /** @param  array{failurePercent: float, fromMinutes: int, toMinutes: int, slowdown?: float}|null  $incident */
    public static function job(string $name, string $queue, float $perMinute, float $milliseconds, float $failurePercent = 0, ?array $incident = null): self
    {
        return new self(EventType::JobAttempt, $name, $name, $perMinute, $milliseconds, $failurePercent, incident: $incident, queue: $queue);
    }

    public static function task(string $command, string $cron, int $everyMinutes, float $milliseconds): self
    {
        return new self(
            EventType::ScheduledTask, "{$command},{$cron},UTC", $command, 0, $milliseconds, everyMinutes: $everyMinutes, cron: $cron,
        );
    }

    public static function exception(string $key, string $title, float $perMinute, int $fromMinutes, int $toMinutes): self
    {
        return new self(EventType::Exception, $key, $title, $perMinute, lifetime: ['fromMinutes' => $fromMinutes, 'toMinutes' => $toMinutes]);
    }

    public function hash(): string
    {
        return GroupHash::of($this->key);
    }
}
