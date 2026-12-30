<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Enums\MemberRole;
use App\Core\Enums\Severity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Membership extends Model
{
    protected $guarded = [];

    /** @var array<string, mixed> */
    protected $attributes = [
        'sees_all_projects' => true,
        'is_notified' => false,
        'notified_severity' => 'warning',
        'is_notified_of_all_projects' => true,
    ];

    /** @return BelongsTo<Workspace, $this> */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The chosen projects, which count only while the member does not see all of them.
     *
     * @return BelongsToMany<Project, $this>
     */
    public function projects(): BelongsToMany
    {
        return $this->belongsToMany(Project::class);
    }

    /**
     * The projects chosen for mail, which count only while the member does not want mail about all of them.
     *
     * @return BelongsToMany<Project, $this>
     */
    public function notificationProjects(): BelongsToMany
    {
        return $this->belongsToMany(Project::class, 'membership_notification_project');
    }

    /**
     * Only an active membership opens the workspace.
     *
     * @param  Builder<Membership>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->whereNull($query->qualifyColumn('invited_at'))->whereNull($query->qualifyColumn('blocked_at'));
    }

    public function seesAllProjects(): bool
    {
        return $this->role === MemberRole::Owner || $this->sees_all_projects;
    }

    /** @return list<int>|null Null means every project. */
    public function visibleProjectIds(): ?array
    {
        if ($this->seesAllProjects()) {
            return null;
        }

        return array_values($this->projects->pluck('id')->sort()->all());
    }

    public function seesProject(int $projectId): bool
    {
        return $this->seesAllProjects() || $this->projects->contains('id', $projectId);
    }

    public function hasNotifiedProjects(): bool
    {
        return $this->is_notified_of_all_projects || $this->notificationProjects->isNotEmpty();
    }

    /** @return list<int>|null Null means every project the member sees. */
    public function notifiedProjectIds(): ?array
    {
        return $this->is_notified_of_all_projects ? null : array_values($this->notificationProjects->pluck('id')->sort()->all());
    }

    public function isBlocked(): bool
    {
        return $this->blocked_at !== null;
    }

    /**
     * An invitation gives no access until the person accepts it.
     */
    public function isPending(): bool
    {
        return $this->invited_at !== null || $this->user->isPending();
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'role' => MemberRole::class,
            'sees_all_projects' => 'boolean',
            'is_notified' => 'boolean',
            'notified_severity' => Severity::class,
            'is_notified_of_all_projects' => 'boolean',
            'invited_at' => 'immutable_datetime',
            'blocked_at' => 'immutable_datetime',
            'last_seen_at' => 'immutable_datetime',
        ];
    }
}
