<?php

declare(strict_types=1);

namespace App\Http\Api\Controllers;

use App\Core\Enums\EventType;
use App\Http\Api\Queries\EventsQuery;
use App\Http\Api\Queries\MetricGroupsQuery;
use App\Http\Api\Queries\MetricRange;
use App\Http\Api\Queries\MetricSeriesQuery;
use App\Http\Api\Resources\EventResource;
use App\Http\Api\Support\Answer;
use App\Models\Environment;
use App\Models\Event;
use App\Models\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class MetricController
{
    private const string GROUP_HASH = 'regex:/^[0-9a-f]{32}$/';

    public function series(Request $request, Workspace $workspace, Environment $environment, MetricSeriesQuery $series): JsonResponse
    {
        $input = $request->validate([...$this->metricRules(), 'group' => ['nullable', 'string', self::GROUP_HASH]]);

        return Answer::record($series->read(
            $environment,
            EventType::from($input['type'] ?? EventType::Request->value),
            MetricRange::from($input['range'] ?? MetricRange::Day->value),
            $input['group'] ?? '',
        ));
    }

    public function groups(Request $request, Workspace $workspace, Environment $environment, MetricGroupsQuery $groups): JsonResponse
    {
        $input = $request->validate([
            ...$this->metricRules(),
            'sort' => ['nullable', Rule::in(['count', 'failures', 'p95'])],
            'search' => ['nullable', 'string', 'max:200'],
            'cursor' => ['nullable', 'string', 'max:500'],
        ]);
        $page = $groups->read(
            $environment,
            EventType::from($input['type'] ?? EventType::Request->value),
            MetricRange::from($input['range'] ?? MetricRange::Day->value),
            $input['sort'] ?? 'count',
            $input['search'] ?? null,
            $input['cursor'] ?? null,
        );

        return Answer::list($page->rows, $page->nextCursor);
    }

    public function events(Request $request, Workspace $workspace, Environment $environment, EventsQuery $events): JsonResponse
    {
        $input = $request->validate([
            'type' => ['nullable', Rule::enum(EventType::class)],
            'group' => ['nullable', 'string', self::GROUP_HASH],
            'status' => ['nullable', 'string', 'max:30'],
            'cursor' => ['nullable', 'string', 'max:500'],
        ]);
        $page = $events->ofEnvironment(
            $environment->id,
            $input['type'] ?? null,
            $input['group'] ?? null,
            $input['status'] ?? null,
            $input['cursor'] ?? null,
        );

        return Answer::list(array_map(EventResource::summary(...), $page->rows), $page->nextCursor);
    }

    public function event(Workspace $workspace, Event $event, EventsQuery $events): JsonResponse
    {
        return Answer::record(EventResource::detail($event, $events->related($event)));
    }

    /** @return array<string, list<mixed>> */
    private function metricRules(): array
    {
        return [
            'type' => ['nullable', Rule::enum(EventType::class)],
            'range' => ['nullable', Rule::enum(MetricRange::class)],
        ];
    }
}
