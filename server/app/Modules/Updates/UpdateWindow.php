<?php

declare(strict_types=1);

namespace App\Modules\Updates;

use Carbon\CarbonImmutable;

/**
 * The hours in which updates install themselves. A window belongs to the day it starts on and may end on the next one.
 * Its length is real time, so a clock change moves the end and never the start.
 */
final readonly class UpdateWindow
{
    private const int DAYS_OF_WEEK = 7;

    /** @param  list<int>  $days  From 1 for Monday to 7 for Sunday. An empty list means every day. */
    public function __construct(
        private string $startsAt,
        private int $hours,
        private array $days,
        private string $timezone,
    ) {}

    public static function configured(): self
    {
        return new self(
            (string) (config('monitor.updates.starts_at') ?? UpdatesSection::STARTS_AT),
            (int) (config('monitor.updates.window_hours') ?? UpdatesSection::WINDOW_HOURS),
            array_values(array_map(intval(...), (array) config('monitor.updates.days'))),
            (string) config('monitor.defaults.timezone'),
        );
    }

    public function isOpen(CarbonImmutable $now): bool
    {
        foreach ([-1, 0] as $offset) {
            $start = $this->startOn($now, $offset);

            if ($start !== null && $now->greaterThanOrEqualTo($start) && $now->lessThan($start->addHours($this->hours))) {
                return true;
            }
        }

        return false;
    }

    public function nextStart(CarbonImmutable $now): ?CarbonImmutable
    {
        foreach (range(0, self::DAYS_OF_WEEK) as $offset) {
            $start = $this->startOn($now, $offset);

            if ($start?->greaterThan($now) === true) {
                return $start;
            }
        }

        return null;
    }

    private function startOn(CarbonImmutable $now, int $offsetInDays): ?CarbonImmutable
    {
        $day = $now->setTimezone($this->timezone)->startOfDay()->addDays($offsetInDays);

        if ($this->days !== [] && ! in_array($day->dayOfWeekIso, $this->days, true)) {
            return null;
        }

        return CarbonImmutable::parse("{$day->toDateString()} {$this->startsAt}", $this->timezone)->utc();
    }
}
