<?php

declare(strict_types=1);

namespace App\Http\Api\Queries;

use App\Core\Enums\MemberRole;
use App\Http\Api\Resources\ProblemResource;
use App\Http\Api\Support\Access;
use App\Models\Problem;
use App\Models\ProblemActivity;
use App\Modules\Issues\FixService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;

final readonly class ProblemDetails
{
    private const int SHOWN_ACTIVITIES = 200;

    private const int SHOWN_CHILDREN = 100;

    public function __construct(
        private ProblemsQuery $problems,
        private ProblemHistogram $histogram,
        private FixService $fixes,
    ) {}

    /** @return array<string, mixed> */
    public function read(int $problemId, Access $access): array
    {
        $related = fn (Relation $problems): Builder => $access->withinRelated($problems->getQuery())
            ->with(['environment.project', 'service:id,name', 'owner:id,name', 'issue'])
            ->withCount(['children' => $access->withinRelated(...)]);
        $problem = $this->problems->withSummary($access, ['*'])
            ->with([
                'environment.project.issueConnection',
                'parent' => $related,
                'children' => fn (Relation $children) => $related($children)
                    ->orderBy('severity')->orderByDesc('last_seen_at')->limit(self::SHOWN_CHILDREN),
            ])
            ->findOrFail($problemId);

        $problem->setRelation('activities', $problem->activities()
            ->with('user:id,name')
            ->orderByDesc('id')
            ->limit(self::SHOWN_ACTIVITIES)
            ->get()
            ->sortBy(fn (ProblemActivity $activity): int => $activity->id)
            ->values());

        return ProblemResource::detail($problem, $this->histogram->read($problem), $this->permissions($problem, $access->role));
    }

    /** @return array{act: bool, createIssue: bool, proposeFix: bool} */
    private function permissions(Problem $problem, MemberRole $role): array
    {
        $connection = $problem->environment->project->issueConnection;

        return [
            'act' => $role->canAct(),
            'createIssue' => $role->canAct() && $problem->issue === null && $connection !== null && $connection->is_enabled,
            'proposeFix' => $role->canAct() && $this->fixes->isAvailable($problem),
        ];
    }
}
