<?php

declare(strict_types=1);

namespace App\Modules\Live;

use App\Core\Enums\MemberRole;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Decides who hears a signal. Members who see every project share the topic of the workspace. A limited member has an
 * own topic, which gets only what the member may see at the moment of the signal.
 */
final class Listeners
{
    /**
     * @param  int|null  $projectId  Null for a change that belongs to no project.
     * @return non-empty-list<string>
     */
    public function of(int $workspaceId, ?int $projectId): array
    {
        $limited = DB::table('memberships')
            ->where('workspace_id', $workspaceId)
            ->where('sees_all_projects', false)
            ->whereNot('role', MemberRole::Owner->value)
            ->whereNull('invited_at')
            ->whereNull('blocked_at')
            ->when($projectId !== null, fn (Builder $query) => $query->whereExists(fn (Builder $chosen) => $chosen
                ->from('membership_project')
                ->whereColumn('membership_project.membership_id', 'memberships.id')
                ->where('membership_project.project_id', $projectId)))
            ->orderBy('id')
            ->pluck('id');

        return [self::ofWorkspace($workspaceId), ...array_values($limited->map(fn (mixed $id): string => self::ofMember((int) $id))->all())];
    }

    /** @return list<string> */
    public function topicsFor(User $user): array
    {
        return array_values($user->activeMemberships()->orderBy('id')->get()
            ->map(fn (Membership $membership): string => $membership->seesAllProjects()
                ? self::ofWorkspace($membership->workspace_id)
                : self::ofMember($membership->id))
            ->all());
    }

    private static function ofWorkspace(int $workspaceId): string
    {
        return "workspaces/{$workspaceId}";
    }

    private static function ofMember(int $membershipId): string
    {
        return "members/{$membershipId}";
    }
}
