<?php

declare(strict_types=1);

namespace App\Modules\Problems\Detectors;

use App\Core\Enums\EventType;
use App\Models\Environment;
use App\Models\MetricBucket;
use Illuminate\Database\Eloquent\Builder;

/**
 * Reads the minute buckets of the last minutes.
 */
final class RecentMetrics
{
    public const string ALL_GROUPS = '';

    /**
     * @param  'count'|'failures'  $column
     * @param  list<string>  $groupHashes
     * @return array<string, int>
     */
    public function sums(Environment $environment, EventType $type, string $column, array $groupHashes, int $minutes): array
    {
        if ($groupHashes === []) {
            return [];
        }

        return $this->buckets($environment, $type, $minutes)
            ->whereIn('group_hash', $groupHashes)
            ->toBase()
            ->selectRaw("group_hash, sum({$column}) as amount")
            ->groupBy('group_hash')
            ->pluck('amount', 'group_hash')
            ->map(fn (mixed $amount): int => (int) $amount)
            ->all();
    }

    /**
     * @return Builder<MetricBucket>
     */
    public function buckets(Environment $environment, EventType $type, int $minutes): Builder
    {
        return MetricBucket::query()
            ->where('environment_id', $environment->id)
            ->where('resolution', 'minute')
            ->where('type', $type)
            ->where('starts_at', '>', now()->subMinutes($minutes));
    }
}
