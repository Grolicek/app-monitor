<?php

declare(strict_types=1);

namespace App\Modules\Account\Support;

use App\Core\Enums\AccountSource;
use App\Core\Enums\MemberRole;
use App\Models\Membership;
use App\Models\User;
use App\Modules\Account\Directory\DirectorySettings;
use App\Modules\Account\Oidc\OidcSettings;
use App\Modules\System\Administrators;

/**
 * What a reader may do with the account behind a membership. An account that several workspaces share belongs to none
 * of their owners, and nobody manages the own account here, because the profile asks for the password.
 */
final readonly class AccountRights
{
    public function __construct(private DirectorySettings $directory, private OidcSettings $oidc, private Administrators $administrators) {}

    public function mayManage(User $reader, Membership $membership): bool
    {
        return ! $membership->user->is($reader) && $this->isInChargeOf($reader, $membership);
    }

    public function mayChangeSource(User $reader, Membership $membership): bool
    {
        $others = array_filter($this->sources($membership->user), fn (AccountSource $source): bool => $source !== $membership->user->source);

        return $others !== [] && $this->isInChargeOf($reader, $membership);
    }

    public function mayChangeAdministrator(User $reader, User $user): bool
    {
        if (! $reader->is_administrator || $user->isPending()) {
            return false;
        }

        return ! $user->is_administrator
            || (! $this->administrators->isLastLocal($user) && $this->administrators->active()->whereKeyNot($user->id)->exists());
    }

    public function mayRemove(Membership $membership): bool
    {
        if ($this->administrators->isLastLocalWithout($membership)) {
            return false;
        }

        if ($membership->role !== MemberRole::Owner) {
            return true;
        }

        return Membership::query()
            ->active()
            ->where('workspace_id', $membership->workspace_id)
            ->where('role', MemberRole::Owner)
            ->whereRelation('user', 'invited_at', null)
            ->whereKeyNot($membership->id)
            ->exists();
    }

    /** @return list<AccountSource> The sources that work at the moment, and always the present one. */
    public function sources(User $user): array
    {
        return array_values(array_filter(AccountSource::cases(), fn (AccountSource $source): bool => $source === $user->source || $this->isOpen($source, $user)));
    }

    public function isOpen(AccountSource $source, ?User $user = null): bool
    {
        return match ($source) {
            AccountSource::Local => PasswordPolicy::isOpenToEverybody() || $user?->is_administrator === true,
            AccountSource::Directory => $this->directory->isEnabled,
            AccountSource::Sso => $this->oidc->isEnabled(),
        };
    }

    /**
     * An invitation gives no power over an account that its person already uses.
     */
    private function isInChargeOf(User $reader, Membership $membership): bool
    {
        if ($reader->is_administrator) {
            return true;
        }

        $user = $membership->user;
        $hasAccepted = $membership->invited_at === null || $user->isPending();

        return $hasAccepted
            && ! $user->is_administrator
            && $user->memberships()->whereKeyNot($membership->id)->doesntExist();
    }
}
