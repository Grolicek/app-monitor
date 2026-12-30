<?php

declare(strict_types=1);

namespace App\Modules\System\Http;

use App\Core\Enums\MemberRole;
use App\Http\Api\Support\Answer;
use App\Http\Api\Support\Format;
use App\Models\Membership;
use App\Models\User;
use App\Models\Workspace;
use App\Modules\Account\Actions\WorkspaceSlug;
use App\Modules\System\Audit\AuditLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class WorkspaceController
{
    public function index(Request $request): JsonResponse
    {
        $workspaces = $this->workspaces($request->user())->orderBy('name')->orderBy('id')->get();

        return Answer::list($workspaces->map($this->row(...))->all());
    }

    public function store(Request $request, WorkspaceSlug $slug): JsonResponse
    {
        $input = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'locale' => ['required', Rule::in(['en', 'sk'])],
            'timezone' => ['required', 'timezone:all'],
        ], attributes: ['name' => __('fields.name.workspace')]);
        $user = $request->user();

        $workspace = DB::transaction(function () use ($input, $slug, $user): Workspace {
            $workspace = Workspace::query()->create([...$input, 'slug' => $slug->for($input['name'])]);
            $workspace->memberships()->create(['user_id' => $user->id, 'role' => MemberRole::Owner]);
            AuditLog::record('workspace.created', $workspace, workspace: $workspace);

            return $workspace;
        });

        return $this->answer($user, $workspace->id, 201);
    }

    public function join(Request $request, string $id): JsonResponse
    {
        $user = $request->user();
        $workspace = Workspace::query()->findOrFail((int) $id);

        DB::transaction(function () use ($user, $workspace): void {
            $membership = Membership::query()->firstOrNew(['workspace_id' => $workspace->id, 'user_id' => $user->id]);
            $isOwner = $membership->exists && $membership->role === MemberRole::Owner && ! $membership->isBlocked() && $membership->invited_at === null;

            if ($isOwner) {
                return;
            }

            $membership->fill(['role' => MemberRole::Owner, 'sees_all_projects' => true, 'invited_at' => null, 'blocked_at' => null])->save();
            $membership->projects()->detach();
            AuditLog::record('workspace.joined', $workspace, workspace: $workspace);
        });

        return $this->answer($user, $workspace->id, 200);
    }

    private function answer(User $user, int $id, int $status): JsonResponse
    {
        return Answer::record($this->row($this->workspaces($user)->findOrFail($id)), $status);
    }

    /** @return Builder<Workspace> */
    private function workspaces(User $user): Builder
    {
        return Workspace::query()
            ->withCount(['users', 'projects'])
            ->with(['memberships' => fn ($memberships) => $memberships->active()->where('user_id', $user->id)]);
    }

    /** @return array<string, mixed> */
    private function row(Workspace $workspace): array
    {
        return [
            'id' => $workspace->id,
            'slug' => $workspace->slug,
            'name' => $workspace->name,
            'users' => $workspace->users_count,
            'projects' => $workspace->projects_count,
            'role' => $workspace->memberships->first()?->role->value,
            'createdAt' => Format::time($workspace->created_at),
        ];
    }
}
