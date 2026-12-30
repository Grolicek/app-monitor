<?php

declare(strict_types=1);

namespace App\Http\Api\Queries;

use App\Http\Api\Support\Format;
use App\Models\Problem;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class ProblemHistogram
{
    private const int HOURS = 48;

    /** @return list<array{startsAt: string|null, count: int}> */
    public function read(Problem $problem): array
    {
        $firstHour = CarbonImmutable::now()->startOfHour()->subHours(self::HOURS - 1);
        $counts = $this->counts($problem, $firstHour);
        $slots = [];

        for ($hour = 0; $hour < self::HOURS; $hour++) {
            $startsAt = $firstHour->addHours($hour);
            $slots[] = ['startsAt' => Format::time($startsAt), 'count' => (int) ($counts[$startsAt->getTimestamp()] ?? 0)];
        }

        return $slots;
    }

    /** @return array<int, int> */
    private function counts(Problem $problem, CarbonImmutable $firstHour): array
    {
        $source = ProblemSource::of($problem);

        if ($source === null) {
            return [];
        }

        return DB::table('metric_buckets')
            ->where('environment_id', $problem->environment_id)
            ->where('resolution', 'hour')
            ->where('type', $source->type->value)
            ->where('group_hash', $source->groupHash)
            ->where('starts_at', '>=', $firstHour)
            ->selectRaw('extract(epoch from starts_at)::bigint as started, '.($source->countsFailures ? 'failures' : 'count').' as amount')
            ->pluck('amount', 'started')
            ->all();
    }
}
