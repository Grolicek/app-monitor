<?php

declare(strict_types=1);

namespace App\Modules\Problems\Notifications;

use App\Core\Enums\Severity;
use App\Models\Membership;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Finds the members who want mail and may read what it says. Only a confirmed address counts.
 */
final class MemberSelector
{
    /**
     * @return Collection<int, Membership>
     */
    public function of(Workspace $workspace): Collection
    {
        return $this->reachable()->where('workspace_id', $workspace->id)->orderBy('id')->get()->toBase();
    }

    /**
     * @return Collection<int, Membership>
     */
    public function ordinary(Workspace $workspace, int $projectId, ?Severity $severity): Collection
    {
        return $this->of($workspace)
            ->filter(fn (Membership $member): bool => $this->covers($member, $projectId, $severity))
            ->values();
    }

    /**
     * @param  list<int>  $ids
     * @return Collection<int, Membership>
     */
    public function among(array $ids, int $projectId): Collection
    {
        if ($ids === []) {
            return new Collection;
        }

        return $this->reachable()->whereKey($ids)->orderBy('id')->get()->toBase()
            ->filter(fn (Membership $member): bool => $this->covers($member, $projectId, null))
            ->values();
    }

    public function isReachable(Membership $member): bool
    {
        return $this->reachable()->whereKey($member->id)->exists();
    }

    public function covers(Membership $member, int $projectId, ?Severity $severity): bool
    {
        $isChosen = $member->is_notified_of_all_projects || $member->notificationProjects->contains('id', $projectId);

        return $isChosen && $member->seesProject($projectId) && ($severity === null || $severity->isAtLeast($member->notified_severity));
    }

    /**
     * @return Builder<Membership>
     */
    private function reachable(): Builder
    {
        return Membership::query()
            ->active()
            ->with(['user', 'projects:id', 'notificationProjects:id'])
            ->where('is_notified', true)
            ->whereHas('user', fn (Builder $user) => $user->whereNull('invited_at')->whereNotNull('email_verified_at'));
    }
}
