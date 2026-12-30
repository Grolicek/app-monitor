<?php

declare(strict_types=1);

namespace App\Modules\Ingest\Reading;

use Carbon\CarbonImmutable;
use Cron\CronExpression;
use DateTimeZone;
use Throwable;

/**
 * Name and timing of a scheduled task, which together tell one task from another.
 */
final readonly class TaskIdentity
{
    private function __construct(
        public string $name,
        public string $cron,
        public string $timezone,
        public int $repeatSeconds,
    ) {}

    public static function from(Fields $task, string $repeatField): ?self
    {
        $name = $task->text('name', 1000);
        $cron = $task->text('cron', 100);
        $timezone = $task->text('timezone', 60) ?? 'UTC';

        if ($name === null || $cron === null || ! CronExpression::isValidExpression($cron) || ! self::isTimezone($timezone)) {
            return null;
        }

        return new self($name, $cron, $timezone, $task->integer($repeatField, 0, 60) ?? 0);
    }

    public function groupKey(): string
    {
        $key = "{$this->name},{$this->cron},{$this->timezone}";

        return $this->repeatSeconds > 0 ? "{$key},{$this->repeatSeconds}" : $key;
    }

    public function nextDueAfter(CarbonImmutable $moment): ?CarbonImmutable
    {
        if ($this->repeatSeconds > 0) {
            $repetition = $moment->addSeconds($this->repeatSeconds);

            if ($repetition->isSameMinute($moment)) {
                return $repetition;
            }
        }

        try {
            $next = (new CronExpression($this->cron))->getNextRunDate($moment, 0, false, $this->timezone);
        } catch (Throwable) {
            return null;
        }

        return CarbonImmutable::instance($next)->utc();
    }

    private static function isTimezone(string $timezone): bool
    {
        try {
            new DateTimeZone($timezone);
        } catch (Throwable) {
            return false;
        }

        return true;
    }
}
