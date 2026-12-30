<?php

declare(strict_types=1);

namespace App\Modules\System;

use App\Core\Enums\AccountSource;
use App\Models\Membership;
use App\Models\User;
use App\Modules\System\Audit\AuditLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Gives and takes the right over the whole installation. Somebody with a password of this server always keeps it,
 * because that is the way in when the directory or the provider is down.
 */
final class Administrators
{
    public function grant(User $user): void
    {
        $this->change($user, true);
    }

    /**
     * @throws ValidationException
     */
    public function revoke(User $user): void
    {
        DB::transaction(function () use ($user): void {
            $this->ensureOneRemainsWithout($user);
            $this->change($user, false);
        });
    }

    /**
     * Call it inside a transaction before a person loses the right.
     *
     * @throws ValidationException
     */
    public function ensureOneRemainsWithout(User $leaving): void
    {
        $this->lock();

        if ($this->isLast($this->active(), $leaving)) {
            throw ValidationException::withMessages(['isAdministrator' => __('The installation needs at least one administrator.')]);
        }

        $this->ensureLocalOneRemainsWithout($leaving, 'isAdministrator');
    }

    /**
     * Call it inside a transaction before a person loses the local password or the access.
     *
     * @throws ValidationException
     */
    public function ensureLocalOneRemainsWithout(User $leaving, string $field): void
    {
        $this->lock();

        if ($this->isLastLocal($leaving)) {
            throw ValidationException::withMessages([$field => __('This is the last administrator with a password of this server, who can enter when everything else fails. Make a different local account an administrator first.')]);
        }
    }

    public function isLastLocal(User $user): bool
    {
        return $this->isLast($this->local(), $user);
    }

    /**
     * Whether an administrator would lose the last place where the access is open.
     */
    public function isLastLocalWithout(Membership $membership): bool
    {
        return $membership->user->is_administrator
            && $membership->user->activeMemberships()->whereKeyNot($membership->id)->doesntExist()
            && $this->isLastLocal($membership->user);
    }

    /** @return Builder<User> */
    public function active(): Builder
    {
        return User::query()->where('is_administrator', true)->whereNull('invited_at')->whereNull('directory_disabled_at');
    }

    /**
     * Administrators who enter with a password of this server and are not blocked everywhere.
     *
     * @return Builder<User>
     */
    public function local(): Builder
    {
        return $this->active()
            ->where('source', AccountSource::Local)
            ->where(fn (Builder $user) => $user->whereHas('activeMemberships')->orWhereDoesntHave('memberships'));
    }

    /**
     * Two people who take the right from each other at the same moment wait here for one another.
     */
    public function lock(): void
    {
        User::query()->where('is_administrator', true)->orderBy('id')->lockForUpdate()->pluck('id');
    }

    /** @param  Builder<User>  $group */
    private function isLast(Builder $group, User $user): bool
    {
        $ids = $group->orderBy('id')->limit(2)->pluck('id');

        return $ids->count() === 1 && $ids[0] === $user->id;
    }

    private function change(User $user, bool $isAdministrator): void
    {
        if ($user->is_administrator === $isAdministrator) {
            return;
        }

        $user->forceFill(['is_administrator' => $isAdministrator])->save();
        AuditLog::record('account.changed', $user, ['isAdministrator' => [! $isAdministrator, $isAdministrator]]);
    }
}
