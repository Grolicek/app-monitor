<?php

declare(strict_types=1);

namespace App\Modules\Account\Actions;

use App\Core\Enums\AccountSource;
use App\Core\Enums\MemberRole;
use App\Models\Membership;
use App\Models\Problem;
use App\Models\Project;
use App\Models\User;
use App\Models\Workspace;
use App\Modules\Account\Directory\Directory;
use App\Modules\Account\Directory\DirectoryAccounts;
use App\Modules\Account\Notifications\InvitationNotification;
use App\Modules\Account\Sessions\AccountSessions;
use App\Modules\Account\Support\MailDelivery;
use App\Modules\Account\Support\MemberChange;
use App\Modules\System\Administrators;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final readonly class MemberManager
{
    private const int TRANSACTION_ATTEMPTS = 3;

    public function __construct(private AccountLinks $links, private NotificationSettings $notifications, private Directory $directory, private DirectoryAccounts $directoryAccounts, private AccountSessions $sessions, private Administrators $administrators) {}

    /**
     * Nobody becomes a member here. The person accepts through the link, which leaves the server by mail when it can.
     *
     * @return array{membership: Membership, inviteUrl: string|null, isMailed: bool}
     */
    public function invite(Workspace $workspace, User $inviter, string $name, string $email, MemberChange $access, AccountSource $source = AccountSource::Local): array
    {
        $membership = DB::transaction(fn (): Membership => $this->openInvitation($workspace, $name, mb_strtolower($email), $access, $source), self::TRANSACTION_ATTEMPTS);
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

    /**
     * The directory already knows this person, so the access starts at once and needs no invitation.
     */
    public function addFromDirectory(Workspace $workspace, string $username, MemberChange $access): Membership
    {
        $person = $this->directory->expect($username);

        try {
            return DB::transaction(function () use ($workspace, $person, $access): Membership {
                $user = $this->directoryAccounts->open($person, $workspace->locale, 'username');
                $membership = $workspace->memberships()->where('user_id', $user->id)->first();

                if ($membership !== null) {
                    $this->ensureOpenInvitation($membership->setRelation('user', $user), 'username');
                }

                $membership ??= $workspace->memberships()->create(['user_id' => $user->id, 'role' => $access->role]);
                $membership->invited_at = null;
                $membership->save();
                $this->change($membership, $access);

                return $membership->setRelation('user', $user);
            }, self::TRANSACTION_ATTEMPTS);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['username' => __('This address belongs to another account.')]);
        }
    }

    public function change(Membership $membership, MemberChange $change): void
    {
        DB::transaction(function () use ($membership, $change): void {
            $this->lock($membership);

            if ($change->isBlocked === true || ($change->role !== null && $change->role !== MemberRole::Owner)) {
                $this->protectLastOwner($membership);
            }

            if ($change->isBlocked === true) {
                $this->protectLastAdministrator($membership);
            }

            $membership->role = $change->role ?? $membership->role;

            if ($change->isBlocked !== null) {
                $membership->blocked_at = $change->isBlocked ? $membership->blocked_at ?? now() : null;
            }

            $this->changeProjects($membership, $change);
            $this->notifications->shrinkToAccess($membership);

            if ($change->notifications !== null) {
                $this->notifications->change($membership, $change->notifications, 'notifications.projectIds');
            }

            $this->releaseProblems($membership);

            if ($change->isBlocked === true) {
                $this->endUselessSessions($membership->user);
            }
        }, self::TRANSACTION_ATTEMPTS);
    }

    /** @param  array{isEnabled?: bool, minimumSeverity?: string, projectIds?: list<int>|null}  $settings */
    public function changeOwnNotifications(Membership $membership, array $settings): void
    {
        DB::transaction(function () use ($membership, $settings): void {
            $this->lock($membership);
            $this->notifications->change($membership, $settings, 'projectIds');
        }, self::TRANSACTION_ATTEMPTS);
    }

    public function remove(Membership $membership): void
    {
        DB::transaction(function () use ($membership): void {
            $this->lock($membership);
            $this->protectLastOwner($membership);
            $this->protectLastAdministrator($membership);
            $this->problemsOf($membership)->update(['owner_id' => null]);
            $membership->delete();

            if (! $membership->isPending()) {
                $this->endUselessSessions($membership->user);
            }

            User::query()
                ->whereKey($membership->user_id)
                ->whereNotNull('invited_at')
                ->whereDoesntHave('memberships')
                ->delete();
        }, self::TRANSACTION_ATTEMPTS);
    }

    /**
     * An assignment takes the same lock, so nobody receives a problem while the access goes away.
     */
    private function lock(Membership $membership): void
    {
        $current = Membership::query()->lockForUpdate()->findOrFail($membership->id);
        $membership->setRawAttributes($current->getAttributes(), sync: true);
        $membership->unsetRelation('projects')->unsetRelation('notificationProjects');
    }

    /**
     * An owner sees every project, so the list of a new owner goes away.
     */
    private function changeProjects(Membership $membership, MemberChange $change): void
    {
        $isOwner = $membership->role === MemberRole::Owner;

        if ($isOwner || $change->changesProjects) {
            $ids = $isOwner ? null : $change->projectIds;
            $this->ensureOwnProjects($membership, $ids ?? []);
            $membership->sees_all_projects = $ids === null;
            $membership->projects()->sync($ids ?? []);
            $membership->unsetRelation('projects');
        }

        $membership->save();
    }

    /** @param  list<int>  $ids */
    private function ensureOwnProjects(Membership $membership, array $ids): void
    {
        $owned = $ids === [] ? 0 : Project::query()->where('workspace_id', $membership->workspace_id)->whereKey($ids)->count();

        if ($owned !== count($ids)) {
            throw ValidationException::withMessages(['projectIds' => __('Choose projects of this workspace.')]);
        }
    }

    private function openInvitation(Workspace $workspace, string $name, string $email, MemberChange $access, AccountSource $source): Membership
    {
        $user = User::query()->where('email', $email)->first() ?? $this->createPendingUser($name, $email, $source);
        $membership = $workspace->memberships()->where('user_id', $user->id)->first();

        if ($membership === null) {
            $membership = $workspace->memberships()->create(['user_id' => $user->id, 'role' => $access->role, 'invited_at' => now()]);
            $this->change($membership, $access);

            return $membership->setRelation('user', $user);
        }

        $this->ensureOpenInvitation($membership->setRelation('user', $user), 'email');

        if ($user->isPending() && $this->mayReceiveLink($user, $workspace)) {
            $user->forceFill(['source' => $source])->save();
        }

        $this->change($membership, $access);

        return $membership;
    }

    private function ensureOpenInvitation(Membership $membership, string $field): void
    {
        if ($membership->isBlocked()) {
            throw ValidationException::withMessages([$field => __('This person is blocked. Unblock them in the list of people.')]);
        }

        if (! $membership->isPending()) {
            throw ValidationException::withMessages([$field => __('This person is already a member.')]);
        }
    }

    /**
     * A person whose last access went away is signed out, and one with another workspace stays signed in there.
     */
    private function endUselessSessions(User $user): void
    {
        if (! $user->isPending() && ! $user->is_administrator && $user->activeMemberships()->doesntExist()) {
            $this->sessions->endAll($user);
        }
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
            $user->source === AccountSource::Sso,
        );

        $user->notify($notification->locale($hasAccount ? $user->locale : $workspace->locale));
    }

    private function createPendingUser(string $name, string $email, AccountSource $source): User
    {
        $user = new User(['name' => $name, 'email' => $email, 'password' => Str::random(64)]);
        $user->forceFill(['invited_at' => now(), 'source' => $source])->save();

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
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $otherOwners = $owners
            ->where('id', '!=', $membership->id)
            ->load('user')
            ->reject(fn (Membership $owner): bool => $owner->isPending() || $owner->isBlocked());

        if ($owners->contains('id', $membership->id) && $otherOwners->isEmpty()) {
            throw ValidationException::withMessages(['role' => __('A workspace needs at least one owner.')]);
        }
    }

    private function protectLastAdministrator(Membership $membership): void
    {
        if ($membership->user->is_administrator && $membership->user->activeMemberships()->whereKeyNot($membership->id)->doesntExist()) {
            $this->administrators->ensureLocalOneRemainsWithout($membership->user, 'role');
        }
    }

    /**
     * Frees the problems that the member cannot reach anymore.
     */
    private function releaseProblems(Membership $membership): void
    {
        $visibleIds = $membership->isBlocked() ? [] : $membership->visibleProjectIds();

        if ($visibleIds !== null) {
            $this->problemsOf($membership)
                ->whereDoesntHave('environment', fn (Builder $environment) => $environment->whereIn('project_id', $visibleIds))
                ->update(['owner_id' => null]);
        }
    }

    /** @return Builder<Problem> */
    private function problemsOf(Membership $membership): Builder
    {
        return Problem::query()
            ->where('owner_id', $membership->user_id)
            ->whereRelation('environment.project', 'workspace_id', $membership->workspace_id);
    }
}
