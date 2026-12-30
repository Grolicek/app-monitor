<?php

declare(strict_types=1);

namespace App\Modules\Problems\Evaluation;

use App\Core\Enums\EventType;
use App\Models\Environment;
use App\Models\Event;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Reads events behind a stored position. The caller owns the transaction, so the position and the counted problems are
 * saved together or not at all.
 */
final class EventCursor
{
    public const string EXCEPTIONS = 'exception_event_id';

    public const string FAILED_JOBS = 'failed_job_event_id';

    private const int MAXIMUM_GROUPS = 500;

    private const int MAXIMUM_WAIT_MILLISECONDS = 2000;

    private const int POLL_MILLISECONDS = 25;

    /**
     * @param  self::EXCEPTIONS|self::FAILED_JOBS  $position
     * @return list<EventGroup>
     */
    public function advance(Environment $environment, string $position, EventType $type, ?string $status = null): array
    {
        EvaluationState::of($environment);
        $state = EvaluationState::query()->lockForUpdate()->findOrFail($environment->id);
        $from = (int) $state->getAttribute($position);
        $to = (int) $this->events($environment, $type)->max('id');

        if ($to <= $from) {
            return [];
        }

        $this->waitForEarlierWriters();

        $groups = $this->groups($environment, $type, $status, $from, $to);

        $state->update([$position => $to]);

        return $groups;
    }

    /**
     * @return list<EventGroup>
     */
    private function groups(Environment $environment, EventType $type, ?string $status, int $from, int $to): array
    {
        $rows = $this->events($environment, $type)
            ->where('id', '>', $from)
            ->where('id', '<=', $to)
            ->when($status !== null, fn (Builder $query) => $query->where('status', $status))
            ->toBase()
            ->selectRaw('group_hash, count(*) as amount, max(id) as latest_id')
            ->groupBy('group_hash')
            ->orderByDesc('amount')
            ->orderBy('latest_id')
            ->limit(self::MAXIMUM_GROUPS + 1)
            ->get();

        if ($rows->count() > self::MAXIMUM_GROUPS) {
            Log::warning('An environment reports too many different problems at once. The rarest ones are left out.', [
                'environment' => $environment->id,
                'type' => $type->value,
            ]);
            $rows = $rows->take(self::MAXIMUM_GROUPS);
        }

        $latest = Event::query()->whereIn('id', $rows->pluck('latest_id'))->get()->keyBy('id');
        $groups = [];

        foreach ($rows as $row) {
            $groups[] = new EventGroup($row->group_hash, (int) $row->amount, $latest[$row->latest_id]);
        }

        return $groups;
    }

    /**
     * A batch that is still being stored can hold smaller ids than the ones already visible. Wait until every such
     * batch has ended, so the position never moves past an event nobody has read.
     */
    private function waitForEarlierWriters(): void
    {
        $earlier = $this->writers();
        $waited = 0;

        while ($earlier !== [] && $waited < self::MAXIMUM_WAIT_MILLISECONDS) {
            usleep(self::POLL_MILLISECONDS * 1000);
            $waited += self::POLL_MILLISECONDS;
            $earlier = array_intersect($earlier, $this->writers());
        }
    }

    /**
     * @return list<string>
     */
    private function writers(): array
    {
        $rows = DB::select(
            "select distinct virtualtransaction from pg_locks
             where relation = 'events'::regclass
                 and database = (select oid from pg_database where datname = current_database())
                 and mode = 'RowExclusiveLock' and granted and pid <> pg_backend_pid()",
        );

        return array_column($rows, 'virtualtransaction');
    }

    /**
     * @return Builder<Event>
     */
    private function events(Environment $environment, EventType $type): Builder
    {
        return Event::query()->where('environment_id', $environment->id)->where('type', $type);
    }
}
