<?php

declare(strict_types=1);

namespace App\Http\Api\Controllers;

use App\Core\Enums\ProblemKind;
use App\Core\Enums\ProblemState;
use App\Core\Enums\Severity;
use App\Http\Api\Queries\EventsQuery;
use App\Http\Api\Queries\ProblemDetails;
use App\Http\Api\Queries\ProblemsQuery;
use App\Http\Api\Resources\EventResource;
use App\Http\Api\Resources\ProblemResource;
use App\Http\Api\Support\Access;
use App\Http\Api\Support\Answer;
use App\Models\Problem;
use App\Models\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class ProblemController
{
    public function index(Request $request, Workspace $workspace, ProblemsQuery $problems): JsonResponse
    {
        $filters = array_filter($request->validate([
            'state' => ['nullable', Rule::in(['unresolved', 'all', ...array_column(ProblemState::cases(), 'value')])],
            'severity' => ['nullable', Rule::enum(Severity::class)],
            'kind' => ['nullable', Rule::enum(ProblemKind::class)],
            'project' => ['nullable', 'string', 'max:255'],
            'environment' => ['nullable', 'integer', 'min:1', 'max_digits:18'],
            'owner' => ['nullable', 'regex:/^(me|\d{1,18})$/'],
            'search' => ['nullable', 'string', 'max:200'],
            'cursor' => ['nullable', 'string', 'max:500'],
        ]), fn (mixed $value): bool => $value !== null);

        $page = $problems->page($workspace, $request->user(), $filters);

        return Answer::list(
            array_map(ProblemResource::summary(...), $page->rows),
            $page->nextCursor,
            ['counts' => $problems->counts($workspace, $request->user())],
        );
    }

    public function show(Request $request, Workspace $workspace, Problem $problem, ProblemDetails $details): JsonResponse
    {
        return Answer::record($details->read($problem->id, Access::role($request)));
    }

    public function events(Request $request, Workspace $workspace, Problem $problem, EventsQuery $events): JsonResponse
    {
        $input = $request->validate(['cursor' => ['nullable', 'string', 'max:500']]);
        $page = $events->ofProblem($problem, $input['cursor'] ?? null);

        return Answer::list(array_map(EventResource::summary(...), $page->rows), $page->nextCursor);
    }
}
