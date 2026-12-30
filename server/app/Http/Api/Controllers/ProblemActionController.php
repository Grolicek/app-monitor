<?php

declare(strict_types=1);

namespace App\Http\Api\Controllers;

use App\Http\Api\Queries\ProblemDetails;
use App\Http\Api\Queries\WorkspaceOverview;
use App\Http\Api\Support\Access;
use App\Http\Api\Support\Answer;
use App\Models\Problem;
use App\Models\User;
use App\Models\Workspace;
use App\Modules\Issues\FixService;
use App\Modules\Issues\IssueException;
use App\Modules\Issues\IssueService;
use App\Modules\Problems\ProblemActions;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final readonly class ProblemActionController
{
    private const int LONGEST_MUTE_MINUTES = 525_600;

    private const int TRANSACTION_ATTEMPTS = 3;

    public function __construct(
        private ProblemActions $actions,
        private ProblemDetails $details,
        private WorkspaceOverview $overview,
    ) {}

    public function acknowledge(Request $request, Workspace $workspace, Problem $problem): JsonResponse
    {
        $this->actions->acknowledge($problem, $request->user());

        return $this->fresh($request, $workspace, $problem);
    }

    public function mute(Request $request, Workspace $workspace, Problem $problem): JsonResponse
    {
        $input = $request->validate(['minutes' => ['nullable', 'integer', 'min:1', 'max:'.self::LONGEST_MUTE_MINUTES]]);
        $minutes = isset($input['minutes']) ? (int) $input['minutes'] : null;
        $this->actions->mute($problem, $request->user(), $minutes);

        return $this->fresh($request, $workspace, $problem);
    }

    public function unmute(Request $request, Workspace $workspace, Problem $problem): JsonResponse
    {
        $this->actions->unmute($problem, $request->user());

        return $this->fresh($request, $workspace, $problem);
    }

    public function resolve(Request $request, Workspace $workspace, Problem $problem): JsonResponse
    {
        $this->actions->resolve($problem, $request->user());

        return $this->fresh($request, $workspace, $problem);
    }

    public function reopen(Request $request, Workspace $workspace, Problem $problem): JsonResponse
    {
        $this->actions->reopen($problem, $request->user());

        return $this->fresh($request, $workspace, $problem);
    }

    public function assign(Request $request, Workspace $workspace, Problem $problem): JsonResponse
    {
        $input = $request->validate(['userId' => ['present', 'nullable', 'integer', 'min:1', 'max_digits:18']]);

        DB::transaction(function () use ($request, $workspace, $problem, $input): void {
            $owner = $input['userId'] === null ? null : $this->assignable($workspace, $problem, (int) $input['userId']);
            $this->actions->assign($problem, $request->user(), $owner);
        }, self::TRANSACTION_ATTEMPTS);

        return $this->fresh($request, $workspace, $problem);
    }

    public function comment(Request $request, Workspace $workspace, Problem $problem): JsonResponse
    {
        $input = $request->validate(['text' => ['required', 'string', 'max:5000']]);
        $this->actions->comment($problem, $request->user(), $input['text']);

        return $this->fresh($request, $workspace, $problem);
    }

    public function createIssue(Request $request, Workspace $workspace, Problem $problem, IssueService $issues): JsonResponse
    {
        $this->reportingFailures('issue', fn () => $issues->create($problem));

        return $this->fresh($request, $workspace, $problem);
    }

    public function proposeFix(Request $request, Workspace $workspace, Problem $problem, FixService $fixes): JsonResponse
    {
        $this->reportingFailures('fix', fn () => $fixes->propose($problem));

        return $this->fresh($request, $workspace, $problem);
    }

    /**
     * The lock keeps the access of the person in place until the problem is theirs.
     */
    private function assignable(Workspace $workspace, Problem $problem, int $userId): User
    {
        $membership = $workspace->memberships()->active()->where('user_id', $userId)->sharedLock()->first();

        if ($membership === null || ! $membership->seesProject($problem->environment->project_id)) {
            throw ValidationException::withMessages(['userId' => __('Choose an active member who can see this project.')]);
        }

        return $membership->user;
    }

    private function reportingFailures(string $field, Closure $action): void
    {
        try {
            $action();
        } catch (IssueException $exception) {
            throw ValidationException::withMessages([$field => $exception->getMessage()]);
        }
    }

    private function fresh(Request $request, Workspace $workspace, Problem $problem): JsonResponse
    {
        $access = Access::of($request);
        $this->overview->forget($workspace, $access);

        return Answer::record($this->details->read($problem->id, $access));
    }
}
