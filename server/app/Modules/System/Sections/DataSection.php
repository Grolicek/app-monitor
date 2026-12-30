<?php

declare(strict_types=1);

namespace App\Modules\System\Sections;

use App\Core\Contracts\ConvertsSettings;
use App\Core\Contracts\DescribesFields;
use App\Core\Contracts\SystemSection;
use Closure;

final class DataSection implements ConvertsSettings, DescribesFields, SystemSection
{
    /** The web server and PHP accept bodies of 26 MB at most. */
    private const int LARGEST_MEGABYTES = 25;

    private const int BYTES_PER_MEGABYTE = 1_000_000;

    public static function key(): string
    {
        return 'data';
    }

    public static function rules(): array
    {
        return [
            'eventDays' => ['required', 'integer', 'between:1,365'],
            'metricDays' => ['required', 'integer', 'between:7,3650'],
            'queueSampleDays' => ['required', 'integer', 'between:1,365'],
            'maximumMegabytes' => ['required', 'integer', 'between:1,'.self::LARGEST_MEGABYTES],
            'requestsPerMinute' => ['required', 'integer', 'between:10,100000'],
        ];
    }

    public static function fields(): array
    {
        return [
            'eventDays' => ['default' => 14],
            'metricDays' => ['default' => 395],
            'queueSampleDays' => ['default' => 14],
            'maximumMegabytes' => ['default' => 25],
            'requestsPerMinute' => ['default' => 600],
        ];
    }

    public static function configPaths(): array
    {
        return [
            'eventDays' => 'monitor.retention.event_days',
            'metricDays' => 'monitor.retention.hour_metric_days',
            'queueSampleDays' => 'monitor.retention.queue_sample_days',
            'requestsPerMinute' => 'monitor.ingest.requests_per_minute',
        ];
    }

    public static function toConfig(array $values): array
    {
        return ['monitor.ingest.maximum_bytes' => (int) $values['maximumMegabytes'] * self::BYTES_PER_MEGABYTE];
    }

    public static function fromConfig(Closure $server): array
    {
        $megabytes = (int) ceil((int) $server('monitor.ingest.maximum_bytes') / self::BYTES_PER_MEGABYTE);

        return ['maximumMegabytes' => max(1, min(self::LARGEST_MEGABYTES, $megabytes))];
    }
}
