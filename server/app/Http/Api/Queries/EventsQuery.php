<?php

declare(strict_types=1);

namespace App\Http\Api\Queries;

use App\Http\Api\Resources\EventResource;
use App\Http\Api\Support\Cursor;
use App\Http\Api\Support\Page;
use App\Models\Event;
use App\Models\Problem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

final class EventsQuery
{
    private const int PAGE_SIZE = 50;

    private const int RELATED_LIMIT = 100;

    /** @return Page<Event> */
    public function ofEnvironment(int $environmentId, ?string $type, ?string $groupHash, ?string $status, ?string $cursor): Page
    {
        $query = $this->inEnvironment($environmentId)
            ->when($type !== null, fn (Builder $query) => $query->where('type', $type))
            ->when($groupHash !== null, fn (Builder $query) => $query->where('group_hash', $groupHash));

        if ($status !== null) {
            $this->filterStatus($query, $status);
        }

        return $this->page($query, $cursor);
    }

    /** @return Page<Event> */
    public function ofProblem(Problem $problem, ?string $cursor): Page
    {
        $source = ProblemSource::of($problem);

        if ($source === null) {
            return new Page([], null);
        }

        $query = $this->inEnvironment($problem->environment_id)->where('type', $source->type);

        if ($source->groupHash !== '') {
            $query->where('group_hash', $source->groupHash);
        }

        if ($source->countsFailures) {
            $this->filterStatus($query, 'failed');
        }

        return $this->page($query, $cursor);
    }

    /** @return Collection<int, Event> */
    public function related(Event $event): Collection
    {
        if ($event->trace_id === null) {
            return new Collection;
        }

        return $this->inEnvironment($event->environment_id)
            ->where('trace_id', $event->trace_id)
            ->whereKeyNot($event->id)
            ->orderBy('occurred_at')
            ->orderBy('id')
            ->limit(self::RELATED_LIMIT)
            ->get();
    }

    /** @return Builder<Event> */
    private function inEnvironment(int $environmentId): Builder
    {
        return Event::query()->select(EventResource::COLUMNS)->where('environment_id', $environmentId);
    }

    /**
     * Accepts an exact status, a status code, a class such as 5xx, or failed for every kind of failure.
     *
     * @param  Builder<Event>  $query
     */
    private function filterStatus(Builder $query, string $status): void
    {
        if ($status === 'failed') {
            $query->where(fn (Builder $failed) => $failed->where('status', 'failed')->orWhere('status_code', '>=', 500));
        } elseif (preg_match('/^[1-5]xx$/', $status) === 1) {
            $query->whereBetween('status_code', [(int) $status[0] * 100, (int) $status[0] * 100 + 99]);
        } elseif (preg_match('/^\d{3}$/', $status) === 1) {
            $query->where('status_code', (int) $status);
        } else {
            $query->where('status', $status);
        }
    }

    /**
     * @param  Builder<Event>  $query
     * @return Page<Event>
     */
    private function page(Builder $query, ?string $cursor): Page
    {
        $position = Cursor::decode($cursor, ['/^\d{1,18}$/']);

        if ($position !== null) {
            $query->where('id', '<', (int) $position[0]);
        }

        $rows = $query->orderByDesc('id')->limit(self::PAGE_SIZE + 1)->get()->all();

        return Page::cut(array_values($rows), self::PAGE_SIZE, fn (Event $event): string => Cursor::encode([$event->id]));
    }
}
