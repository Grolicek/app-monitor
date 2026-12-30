<?php

declare(strict_types=1);

namespace App\Http\Api\Queries;

use App\Core\Enums\EventType;
use App\Core\Metrics\Histogram;
use App\Http\Api\Support\Cursor;
use App\Http\Api\Support\Format;
use App\Http\Api\Support\LikePattern;
use App\Http\Api\Support\Page;
use App\Models\Environment;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Totals per route, job or task. The page position is an offset, because the order changes while events arrive.
 */
final class MetricGroupsQuery
{
    private const int PAGE_SIZE = 50;

    private const float PERCENTILE = 0.95;

    /** @return Page<array<string, mixed>> */
    public function read(
        Environment $environment,
        EventType $type,
        MetricRange $range,
        string $sort,
        ?string $search,
        ?string $cursor,
    ): Page {
        $offset = (int) (Cursor::decode($cursor, ['/^\d{1,6}$/'])[0] ?? 0);
        $rows = $this->totals($environment, $type, $range, $sort, $search, $offset);
        $page = Page::cut($rows, self::PAGE_SIZE, fn (): string => Cursor::encode([$offset + self::PAGE_SIZE]));
        $hashes = array_column($page->rows, 'group_hash');
        $percentiles = $sort === 'p95'
            ? array_column($page->rows, null, 'group_hash')
            : $this->percentiles($environment, $type, $range, $hashes);
        $lastSeen = $this->lastSeen($environment, $type, $hashes);

        return new Page(
            array_map(fn (object $row): array => $this->summary($row, $percentiles, $lastSeen), $page->rows),
            $page->nextCursor,
        );
    }

    /** @return list<object> */
    private function totals(
        Environment $environment,
        EventType $type,
        MetricRange $range,
        string $sort,
        ?string $search,
        int $offset,
    ): array {
        $totals = $this->buckets($environment, $type, $range)
            ->where('group_hash', '!=', '')
            ->when($search !== null, fn (Builder $query) => $query->where('name', 'ilike', LikePattern::contains((string) $search)))
            ->groupBy('group_hash')
            ->select('group_hash')
            ->selectRaw('max(name) as name, sum(count)::bigint as count, sum(failures)::bigint as failures')
            ->selectRaw('sum(duration_sum_us)::bigint as duration_sum, max(starts_at) as last_bucket');

        $query = DB::query()->fromSub($totals, 'totals');

        if ($sort === 'p95') {
            $query
                ->leftJoinSub($this->percentileQuery($environment, $type, $range), 'percentiles', 'percentiles.hash', '=', 'totals.group_hash')
                ->select('totals.*', 'percentiles.p95_bucket', 'percentiles.measured')
                ->orderByRaw('percentiles.p95_bucket desc nulls last');
        } else {
            $query->orderByDesc($sort === 'failures' ? 'failures' : 'count');
        }

        return array_values($query
            ->orderByDesc('count')
            ->orderBy('group_hash')
            ->offset($offset)
            ->limit(self::PAGE_SIZE + 1)
            ->get()
            ->all());
    }

    /**
     * @param  list<string>  $hashes
     * @return array<string, object>
     */
    private function percentiles(Environment $environment, EventType $type, MetricRange $range, array $hashes): array
    {
        if ($hashes === []) {
            return [];
        }

        return $this->percentileQuery($environment, $type, $range, $hashes)->get()->keyBy('hash')->all();
    }

    /** @param  list<string>|null  $hashes */
    private function percentileQuery(Environment $environment, EventType $type, MetricRange $range, ?array $hashes = null): Builder
    {
        $merged = $this->buckets($environment, $type, $range)
            ->crossJoin(DB::raw('lateral jsonb_each_text(histogram) as part(bucket, amount)'))
            ->where('group_hash', '!=', '')
            ->when($hashes !== null, fn (Builder $query) => $query->whereIn('group_hash', $hashes))
            ->groupBy('group_hash', 'part.bucket')
            ->selectRaw('group_hash as hash, part.bucket::int as bucket, sum(part.amount::bigint) as amount');

        $running = DB::query()->fromSub($merged, 'merged')
            ->selectRaw('hash, bucket, sum(amount) over (partition by hash order by bucket) as seen')
            ->selectRaw('sum(amount) over (partition by hash) as total');

        return DB::query()->fromSub($running, 'running')
            ->whereRaw('seen >= greatest(1, ceil(total * ?::numeric))', [self::PERCENTILE])
            ->groupBy('hash')
            ->selectRaw('hash, min(bucket) as p95_bucket, max(total)::bigint as measured');
    }

    /**
     * @param  list<string>  $hashes
     * @return array<string, string>
     */
    private function lastSeen(Environment $environment, EventType $type, array $hashes): array
    {
        if ($hashes === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($hashes), '(?)'));
        $rows = DB::select(
            "select groups.hash, newest.occurred_at
            from (values {$placeholders}) as groups(hash)
            cross join lateral (
                select occurred_at from events
                where environment_id = ? and group_hash = groups.hash and type = ?
                order by id desc limit 1
            ) as newest",
            [...$hashes, $environment->id, $type->value],
        );

        return array_column($rows, 'occurred_at', 'hash');
    }

    private function buckets(Environment $environment, EventType $type, MetricRange $range): Builder
    {
        return DB::table('metric_buckets')
            ->where('environment_id', $environment->id)
            ->where('resolution', $range->groupResolution())
            ->where('type', $type->value)
            ->where('starts_at', '>=', $range->startsAt());
    }

    /**
     * @param  array<string, object>  $percentiles
     * @param  array<string, string>  $lastSeen
     * @return array<string, mixed>
     */
    private function summary(object $row, array $percentiles, array $lastSeen): array
    {
        $bucket = $percentiles[$row->group_hash]->p95_bucket ?? null;
        $measured = (int) ($percentiles[$row->group_hash]->measured ?? 0);

        return [
            'groupHash' => $row->group_hash,
            'name' => $row->name,
            'count' => (int) $row->count,
            'failures' => (int) $row->failures,
            'averageMs' => Format::average((int) $row->duration_sum, $measured),
            'p95' => $bucket === null ? null : Format::milliseconds(Histogram::percentile([(int) $bucket => 1], self::PERCENTILE * 100)),
            'lastSeenAt' => Format::time(CarbonImmutable::parse($lastSeen[$row->group_hash] ?? $row->last_bucket)),
        ];
    }
}
