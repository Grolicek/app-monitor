<?php

declare(strict_types=1);

namespace App\Http\Api\Support;

use App\Core\Enums\MemberRole;
use App\Models\Membership;
use App\Models\Project;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * What the signed in member may see in the workspace of the request. Every read of the API passes through it.
 */
final readonly class Access
{
    private const string ATTRIBUTE = 'monitor.access';

    /** @param  list<int>|null  $projectIds  Null means every project. */
    private function __construct(
        public Membership $membership,
        public Workspace $workspace,
        public MemberRole $role,
        private ?array $projectIds,
    ) {}

    public static function grant(Request $request, Membership $membership): self
    {
        $access = new self($membership, $membership->workspace, $membership->role, $membership->visibleProjectIds());
        $request->attributes->set(self::ATTRIBUTE, $access);

        return $access;
    }

    public static function of(Request $request): self
    {
        $access = $request->attributes->get(self::ATTRIBUTE);
        abort_unless($access instanceof self, 404);

        return $access;
    }

    /** @return Builder<Project> */
    public function projects(): Builder
    {
        return $this->visible(Project::query());
    }

    /**
     * Keeps the records of this workspace whose project the member may see. The path leads from the record to its project.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public function within(Builder $query, string $pathToProject): Builder
    {
        return $query->whereHas($pathToProject, fn (Builder $projects) => $this->visible($projects));
    }

    /**
     * Keeps the visible ones among problems that hang on a visible problem. Costs nothing for a member who sees everything.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $problems
     * @return Builder<TModel>
     */
    public function withinRelated(Builder $problems): Builder
    {
        return $this->projectIds === null ? $problems : $this->within($problems, 'environment.project');
    }

    /**
     * Equal for members of one workspace who see the same projects, and different for all others.
     */
    public function key(): string
    {
        return self::keyOfEverything($this->workspace)
            .($this->projectIds === null ? '' : ':'.hash('xxh128', implode(',', $this->projectIds)));
    }

    public static function keyOfEverything(Workspace $workspace): string
    {
        return (string) $workspace->id;
    }

    /**
     * @template TProject of Model
     *
     * @param  Builder<TProject>  $projects
     * @return Builder<TProject>
     */
    private function visible(Builder $projects): Builder
    {
        $projects->where('workspace_id', $this->workspace->id);

        return $this->projectIds === null ? $projects : $projects->whereKey($this->projectIds);
    }
}
