<?php

declare(strict_types=1);

namespace App\Modules\Problems\Detectors;

use App\Models\Environment;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Finds the one problem behind several signs of the same trouble through the trace their events share. A cause counts
 * when it explains more than half of the latest events.
 */
final class CauseFinder
{
    public const int WINDOW_MINUTES = 60;

    private const int EXCEPTIONS_PER_GROUP = 50;

    private const int REQUESTS = 200;

    private const string FAILED_JOBS_BEHIND_EXCEPTIONS = <<<'SQL'
        with latest as (
            select wanted.group_hash, event.trace_id, event.payload->>'originName' as job, event.payload->>'origin' as origin
            from unnest(cast(:hashes as text[])) as wanted(group_hash)
            cross join lateral (
                select trace_id, payload, occurred_at from events
                where environment_id = :exception_environment and group_hash = wanted.group_hash and type = 'exception'
                order by id desc
                limit :limit
            ) as event
            where event.occurred_at > :since
        ),
        failed as (
            select distinct origins.trace_id, origins.job, attempt.group_hash as job_hash
            from (select distinct trace_id, job from latest where trace_id is not null and job is not null) as origins
            join events as attempt on attempt.environment_id = :attempt_environment and attempt.trace_id = origins.trace_id
                and attempt.type = 'job_attempt' and attempt.status = 'failed' and attempt.name = origins.job
        )
        select latest.group_hash, failed.job_hash, count(*) as amount, count(*) filter (where latest.origin = 'job') as from_jobs
        from latest
        left join failed using (trace_id, job)
        group by latest.group_hash, failed.job_hash
        order by amount desc, failed.job_hash
        SQL;

    private const string EXCEPTIONS_BEHIND_REQUESTS = <<<'SQL'
        with failed as (
            select id, trace_id, payload->'exceptions' is not null as names_exception
            from events
            where environment_id = :request_environment and type = 'request' and status_code >= 500 and occurred_at > :since
            order by occurred_at desc
            limit :limit
        ),
        known as (
            select distinct traces.trace_id, problems.fingerprint
            from (select distinct trace_id from failed where trace_id is not null) as traces
            join events as exception on exception.environment_id = :exception_environment and exception.trace_id = traces.trace_id
                and exception.type = 'exception' and coalesce(exception.payload->>'origin', '') <> 'job'
            join problems on problems.environment_id = :problem_environment and problems.fingerprint = 'exception:' || exception.group_hash
        )
        select failed.id, failed.names_exception, known.fingerprint
        from failed
        left join known using (trace_id)
        SQL;

    /**
     * @param  list<string>  $groupHashes
     * @return array<string, Explanation>
     */
    public function behindExceptions(Environment $environment, array $groupHashes): array
    {
        if ($groupHashes === []) {
            return [];
        }

        $rows = DB::select(self::FAILED_JOBS_BEHIND_EXCEPTIONS, [
            'hashes' => '{'.implode(',', $groupHashes).'}',
            'exception_environment' => $environment->id,
            'attempt_environment' => $environment->id,
            'since' => $this->since(self::WINDOW_MINUTES),
            'limit' => self::EXCEPTIONS_PER_GROUP,
        ]);
        $explanations = [];

        foreach (collect($rows)->groupBy('group_hash') as $groupHash => $jobs) {
            $total = $jobs->sum('amount');
            $explained = $jobs->whereNotNull('job_hash');
            $isExplained = $this->isMost($explained->sum('amount'), $total);
            $explanations[(string) $groupHash] = new Explanation(
                $isExplained ? FailedJobDetector::key().':'.$explained->first()->job_hash : null,
                ! $isExplained && $this->isMost($jobs->sum('from_jobs'), $total),
            );
        }

        return $explanations;
    }

    public function behindServerErrors(Environment $environment, int $minutes): Explanation
    {
        $rows = collect(DB::select(self::EXCEPTIONS_BEHIND_REQUESTS, [
            'request_environment' => $environment->id,
            'exception_environment' => $environment->id,
            'problem_environment' => $environment->id,
            'since' => $this->since($minutes),
            'limit' => self::REQUESTS,
        ]));
        $total = $rows->unique('id')->count();
        $explained = $rows->whereNotNull('fingerprint');

        if ($this->isMost($explained->unique('id')->count(), $total)) {
            return new Explanation((string) $explained->countBy('fingerprint')->sortDesc()->keys()->first());
        }

        $named = $rows->filter(fn (object $row): bool => $row->fingerprint !== null || $row->names_exception);

        return new Explanation(isAwaited: $this->isMost($named->unique('id')->count(), $total));
    }

    private function isMost(int $part, int $total): bool
    {
        return $part * 2 > $total;
    }

    private function since(int $minutes): string
    {
        return CarbonImmutable::now()->subMinutes($minutes)->toIso8601String();
    }
}
