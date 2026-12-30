<?php

declare(strict_types=1);

namespace App\Modules\Account\Actions;

use App\Core\Enums\MemberRole;
use App\Models\Membership;
use App\Models\Problem;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final readonly class MemberManager
{
    public function __construct(private InvitationLinks $links) {}

    /**
     * @return array{membership: Membership, inviteUrl: string|null}
     */
    public function invite(Workspace $workspace, string $name, string $email, MemberRole $role): array
    {
        return DB::transaction(function () use ($workspace, $name, $email, $role): array {
            $user = User::query()->where('email', mb_strtolower($email))->first() ?? $this->createPendingUser($name, $email);
            $membership = $workspace->memberships()->where('user_id', $user->id)->first();

            if ($membership !== null && ! $user->isPending()) {
                throw ValidationException::withMessages(['email' => __('This person is already a member.')]);
            }

            if ($membership === null) {
                $membership = $workspace->memberships()->create(['user_id' => $user->id, 'role' => $role]);
            } else {
                $this->changeRole($membership, $role);
            }

            $membership->setRelation('user', $user);

            return [
                'membership' => $membership,
                'inviteUrl' => $this->mayReceiveLink($user, $workspace) ? $this->links->for($membership) : null,
            ];
        });
    }

    public function changeRole(Membership $membership, MemberRole $role): void
    {
        DB::transaction(function () use ($membership, $role): void {
            if ($role !== MemberRole::Owner) {
                $this->protectLastOwner($membership);
            }

            $membership->update(['role' => $role]);
        });
    }

    public function remove(Membership $membership): void
    {
        DB::transaction(function () use ($membership): void {
            $this->protectLastOwner($membership);
            $this->releaseProblems($membership);
            $membership->delete();

            User::query()
                ->whereKey($membership->user_id)
                ->whereNotNull('invited_at')
                ->whereDoesntHave('memberships')
                ->delete();
        });
    }

    private function createPendingUser(string $name, string $email): User
    {
        $user = new User(['name' => $name, 'email' => mb_strtolower($email), 'password' => Str::random(64)]);
        $user->forceFill(['invited_at' => now()])->save();

        return $user;
    }

    /**
     * A pending person of another workspace keeps the first link, so a second owner cannot take the account over.
     */
    private function mayReceiveLink(User $user, Workspace $workspace): bool
    {
        return $user->isPending() && $user->memberships()->where('workspace_id', '!=', $workspace->id)->doesntExist();
    }

    private function protectLastOwner(Membership $membership): void
    {
        $owners = Membership::query()
            ->where('workspace_id', $membership->workspace_id)
            ->where('role', MemberRole::Owner)
            ->lockForUpdate()
            ->get();

        $otherOwners = $owners
            ->where('id', '!=', $membership->id)
            ->load('user')
            ->reject(fn (Membership $owner): bool => $owner->user->isPending());

        if ($owners->contains('id', $membership->id) && $otherOwners->isEmpty()) {
            throw ValidationException::withMessages(['role' => __('A workspace needs at least one owner.')]);
        }
    }

    private function releaseProblems(Membership $membership): void
    {
        Problem::query()
            ->where('owner_id', $membership->user_id)
            ->whereRelation('environment.project', 'workspace_id', $membership->workspace_id)
            ->update(['owner_id' => null]);
    }
}
