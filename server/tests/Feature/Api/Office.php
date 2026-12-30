<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Core\Enums\MemberRole;
use App\Models\Environment;
use App\Models\Membership;
use App\Models\Project;
use App\Models\User;
use App\Models\Workspace;

final readonly class Office
{
    public function __construct(
        public Workspace $workspace,
        public User $user,
        public Project $project,
        public Environment $environment,
    ) {}

    public static function open(string $slug = 'office', MemberRole $role = MemberRole::Owner): self
    {
        $workspace = Workspace::factory()->create(['slug' => $slug]);
        $user = User::factory()->create();
        Membership::query()->create(['workspace_id' => $workspace->id, 'user_id' => $user->id, 'role' => $role]);
        $project = Project::factory()->for($workspace)->create(['slug' => "{$slug}-shop", 'name' => 'Shop']);
        $environment = Environment::factory()->for($project)->create();

        return new self($workspace, $user, $project, $environment);
    }

    public function member(MemberRole $role): User
    {
        $user = User::factory()->create();
        Membership::query()->create(['workspace_id' => $this->workspace->id, 'user_id' => $user->id, 'role' => $role]);

        return $user;
    }

    /**
     * @param  list<Project>  $projects
     * @param  array<string, mixed>  $changes
     */
    public function limited(array $projects, array $changes = []): Membership
    {
        $membership = Membership::query()->create([
            'workspace_id' => $this->workspace->id,
            'user_id' => User::factory()->create()->id,
            'role' => MemberRole::Member,
            'sees_all_projects' => false,
            ...$changes,
        ]);
        $membership->projects()->attach(array_column($projects, 'id'));

        return $membership->refresh();
    }

    public function membershipOf(User $user): Membership
    {
        return Membership::query()->where('workspace_id', $this->workspace->id)->where('user_id', $user->id)->sole();
    }

    public function url(string $path): string
    {
        return "/api/v1/workspaces/{$this->workspace->slug}/{$path}";
    }
}
