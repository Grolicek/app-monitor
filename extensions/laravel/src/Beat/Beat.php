<?php

declare(strict_types=1);

namespace Monitor\Laravel\Beat;

use Closure;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Queue\QueueManager;
use Monitor\Laravel\Recording\Recorder;
use Monitor\Laravel\Support\Moment;
use Throwable;

/**
 * Everything the monitor needs once a minute, kept away from the requests.
 */
final readonly class Beat
{
    public const string TASK_NAME = 'monitor:beat';

    public const string RAN_AT_KEY = 'monitor:beat';

    private const string SCHEDULE_KEY = 'monitor:schedule';

    private const int EVERY_SECONDS = 60;

    private const int SCHEDULE_SECONDS = 3_600;

    private const int HEARTBEAT_WAIT_SECONDS = 3_600;

    private const int REMEMBER_SECONDS = 86_400;

    public function __construct(
        private Recorder $recorder,
        private Cache $cache,
        private KnownQueues $known,
        private QueueMeter $meter,
        private QueueManager $queues,
        private ScheduleList $schedule,
    ) {}

    public function run(): bool
    {
        if (! $this->recorder->isEnabled) {
            return false;
        }

        $this->attempt(fn () => $this->cache->put(self::RAN_AT_KEY, time(), self::REMEMBER_SECONDS));
        $targets = $this->attempt(fn (): array => $this->known->all()) ?? [];
        $isSent = $this->recorder->sendNow([$this->heartbeat(), ...$this->measurements($targets)]);
        $this->attempt(fn () => $this->sendSchedule());

        foreach ($targets as $target) {
            if ($target->hasWorker) {
                $this->attempt(fn () => $this->sendThrough($target));
            }
        }

        return $isSent;
    }

    /**
     * @return array<string, mixed>
     */
    private function heartbeat(): array
    {
        return array_filter([
            't' => 'monitor-heartbeat',
            'service' => 'scheduler',
            'kind' => 'scheduler',
            'expectedEverySeconds' => self::EVERY_SECONDS,
            'release' => $this->recorder->release(),
            'sentAt' => Moment::now(),
        ]);
    }

    /**
     * @param  array<string, QueueTarget>  $targets
     * @return list<array<string, mixed>>
     */
    private function measurements(array $targets): array
    {
        $queues = array_values(array_filter(array_map($this->meter->measure(...), $targets)));

        return $queues === [] ? [] : [['t' => 'monitor-queues', 'measuredAt' => Moment::now(), 'queues' => $queues]];
    }

    private function sendSchedule(): void
    {
        $record = $this->schedule->record();
        $fingerprint = hash('xxh128', $this->recorder->release().json_encode($record));

        if ($this->attempt(fn () => $this->cache->get(self::SCHEDULE_KEY)) === $fingerprint) {
            return;
        }

        if ($this->recorder->sendNow([[...$record, 'sentAt' => Moment::now()]])) {
            $this->cache->put(self::SCHEDULE_KEY, $fingerprint, self::SCHEDULE_SECONDS);
        }
    }

    /**
     * One heartbeat waits in a queue at most, so a stopped worker does not find a pile of them.
     */
    private function sendThrough(QueueTarget $target): void
    {
        if ($this->cache->add(QueueHeartbeat::waitingKey($target), true, self::HEARTBEAT_WAIT_SECONDS)) {
            $this->queues->connection($target->connection)->pushOn($target->name, new QueueHeartbeat($target->connection, $target->name));
        }
    }

    private function attempt(Closure $step): mixed
    {
        try {
            return $step();
        } catch (Throwable) {
            return null;
        }
    }
}
