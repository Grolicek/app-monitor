<?php

declare(strict_types=1);

namespace App\Modules\Account\Actions;

use App\Core\Enums\MemberRole;
use App\Models\Membership;
use App\Models\Problem;
use App\Models\User;
use App\Models\Workspace;
use App\Modules\Account\Notifications\InvitationNotification;
use App\Modules\Account\Support\MailDelivery;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final readonly class MemberManager
{
    public function __construct(private AccountLinks $links) {}

    /**
     * Nobody becomes a member here. The person accepts through the link, which leaves the server by mail when it can.
     *
     * @return array{membership: Membership, inviteUrl: string|null, isMailed: bool}
     */
    public function invite(Workspace $workspace, User $inviter, string $name, string $email, MemberRole $role): array
    {
        $membership = DB::transaction(fn (): Membership => $this->openInvitation($workspace, $name, mb_strtolower($email), $role));
        $isMailed = MailDelivery::isConfigured();

        if ($isMailed) {
            $this->mail($membership, $workspace, $inviter);
        }

        return [
            'membership' => $membership,
            'inviteUrl' => ! $isMailed && $this->mayReceiveLink($membership->user, $workspace)
                ? $this->links->invitation($membership, isMailed: false)
                : null,
            'isMailed' => $isMailed,
        ];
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

    private function openInvitation(Workspace $workspace, string $name, string $email, MemberRole $role): Membership
    {
        $user = User::query()->where('email', $email)->first() ?? $this->createPendingUser($name, $email);
        $membership = $workspace->memberships()->where('user_id', $user->id)->first();

        if ($membership === null) {
            $membership = $workspace->memberships()->create(['user_id' => $user->id, 'role' => $role, 'invited_at' => now()]);

            return $membership->setRelation('user', $user);
        }

        $membership->setRelation('user', $user);

        if (! $membership->isPending()) {
            throw ValidationException::withMessages(['email' => __('This person is already a member.')]);
        }

        $this->changeRole($membership, $role);

        return $membership;
    }

    private function mail(Membership $membership, Workspace $workspace, User $inviter): void
    {
        $user = $membership->user;
        $hasAccount = ! $user->isPending();
        $notification = new InvitationNotification(
            $this->links->invitation($membership, isMailed: true),
            $workspace->name,
            $inviter->name,
            $hasAccount,
        );

        $user->notify($notification->locale($hasAccount ? $user->locale : $workspace->locale));
    }

    private function createPendingUser(string $name, string $email): User
    {
        $user = new User(['name' => $name, 'email' => $email, 'password' => Str::random(64)]);
        $user->forceFill(['invited_at' => now()])->save();

        return $user;
    }

    /**
     * A pending person of another workspace keeps the first link, so a second owner cannot take the account over. The
     * link of an existing account is safe to show, because it works only while that person is signed in.
     */
    private function mayReceiveLink(User $user, Workspace $workspace): bool
    {
        return ! $user->isPending() || $user->memberships()->where('workspace_id', '!=', $workspace->id)->doesntExist();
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
            ->reject(fn (Membership $owner): bool => $owner->isPending());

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
