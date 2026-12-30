<?php

declare(strict_types=1);

namespace App\Http\Api\Queries;

use Carbon\CarbonImmutable;

/**
 * Time range of a chart with the stored resolution it reads and the width of one shown slot.
 */
enum MetricRange: string
{
    case Hour = '1h';
    case Day = '24h';
    case Week = '7d';
    case Month = '30d';

    public function slotSeconds(): int
    {
        return match ($this) {
            self::Hour => 60,
            self::Day => 900,
            self::Week => 3600,
            self::Month => 14_400,
        };
    }

    public function slots(): int
    {
        return match ($this) {
            self::Hour => 60,
            self::Day => 96,
            self::Week => 168,
            self::Month => 180,
        };
    }

    public function seriesResolution(): string
    {
        return in_array($this, [self::Hour, self::Day], true) ? 'minute' : 'hour';
    }

    public function groupResolution(): string
    {
        return $this === self::Hour ? 'minute' : 'hour';
    }

    public function startsAt(): CarbonImmutable
    {
        $currentSlot = intdiv(CarbonImmutable::now()->getTimestamp(), $this->slotSeconds()) * $this->slotSeconds();

        return CarbonImmutable::createFromTimestampUTC($currentSlot - ($this->slots() - 1) * $this->slotSeconds());
    }
}
