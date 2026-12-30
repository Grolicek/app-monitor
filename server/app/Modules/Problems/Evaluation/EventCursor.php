<?php

declare(strict_types=1);

namespace App\Modules\Problems\Evaluation;

use App\Core\Enums\EventType;
use App\Models\Environment;
use App\Models\Event;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Reads every event once. The caller owns the transaction, so the position and the counted problems are saved together.
 * The position is the highest id that was read and the snapshot of that reading. A batch that was still open then
 * appears later with smaller ids, and its transaction id tells that the snapshot did not contain it.
 */
final class EventCursor
{
    public const string EXCEPTIONS = 'exception';

    public const string FAILED_JOBS = 'failed_job';

    private const int MAXIMUM_GROUPS = 500;

    private const string BEHIND_POSITION = 'id > :position';

    private const string LATE = <<<'SQL'
        id <= :position
            and written_by >= pg_snapshot_xmin(cast(:snapshot as pg_snapshot))
            and not pg_visible_in_snapshot(written_by, cast(:snapshot as pg_snapshot))
            and written_by is distinct from pg_current_xact_id_if_assigned()
        SQL;

    private const string GROUPS = <<<'SQL'
        with unread as materialized (%s)
        select group_hash, count(*) as amount, max(id) as latest_id,
            (select max(id) from unread) as last_id,
            cast(pg_current_snapshot() as text) as snapshot,
            pg_snapshot_xmax(pg_current_snapshot()) < pg_snapshot_xmax(cast(:snapshot as pg_snapshot)) as is_restored
        from unread
        group by group_hash
        order by amount desc, latest_id
        limit :limit
        SQL;

    /**
     * @param  self::EXCEPTIONS|self::FAILED_JOBS  $reader
     * @return list<EventGroup>
     */
    public function advance(Environment $environment, string $reader, EventType $type, ?string $status = null): array
    {
        EvaluationState::of($environment);
        $state = EvaluationState::query()->lockForUpdate()->findOrFail($environment->id);
        $position = (int) $state->getAttribute("{$reader}_event_id");
        $rows = $this->unread($environment, $type, $status, $position, $state->getAttribute("{$reader}_snapshot"));

        if ($rows === []) {
            return [];
        }

        $lastId = max($position, (int) $rows[0]->last_id);

        if ($rows[0]->is_restored) {
            $this->forgetForeignTransactions($environment, $type, $lastId);
        }

        $state->update(["{$reader}_event_id" => $lastId, "{$reader}_snapshot" => $rows[0]->snapshot]);

        return $this->groups($environment, $type, $rows);
    }

    /**
     * @return list<object{group_hash: string, amount: int, latest_id: int, last_id: int, snapshot: string, is_restored: bool|null}>
     */
    private function unread(Environment $environment, EventType $type, ?string $status, int $position, ?string $snapshot): array
    {
        $select = 'select id, group_hash from events where environment_id = :environment and type = :type'
            .($status === null ? '' : ' and status = :status');
        $parts = $snapshot === null ? [self::BEHIND_POSITION] : [self::BEHIND_POSITION, self::LATE];
        $sql = sprintf(self::GROUPS, implode(' union all ', array_map(fn (string $part): string => "{$select} and {$part}", $parts)));
        $values = [
            ':environment' => $environment->id,
            ':type' => $type->value,
            ':status' => $status,
            ':position' => $position,
            ':snapshot' => $snapshot,
            ':limit' => self::MAXIMUM_GROUPS + 1,
        ];
        $bindings = [];
        $sql = preg_replace_callback('/(?<!:):[a-z]+/', function (array $match) use ($values, &$bindings): string {
            $bindings[] = $values[$match[0]];

            return '?';
        }, $sql);

        return array_values(DB::select((string) $sql, $bindings));
    }

    /**
     * @param  non-empty-list<object{group_hash: string, amount: int, latest_id: int}>  $rows
     * @return list<EventGroup>
     */
    private function groups(Environment $environment, EventType $type, array $rows): array
    {
        if (count($rows) > self::MAXIMUM_GROUPS) {
            Log::warning('An environment reports too many different problems at once. The rarest ones are left out.', [
                'environment' => $environment->id,
                'type' => $type->value,
            ]);
            $rows = array_slice($rows, 0, self::MAXIMUM_GROUPS);
        }

        $latest = Event::query()->whereIn('id', array_column($rows, 'latest_id'))->get()->keyBy('id');
        $groups = [];

        foreach ($rows as $row) {
            if ($latest->has($row->latest_id)) {
                $groups[] = new EventGroup($row->group_hash, (int) $row->amount, $latest[$row->latest_id]);
            }
        }

        return $groups;
    }

    /**
     * A database restored from a backup counts its transactions from the start, so the stored ids of the events that
     * were read already would look new one day.
     */
    private function forgetForeignTransactions(Environment $environment, EventType $type, int $lastId): void
    {
        Event::query()
            ->where('environment_id', $environment->id)
            ->where('type', $type)
            ->where('id', '<=', $lastId)
            ->whereNotNull('written_by')
            ->update(['written_by' => null]);
    }
}
