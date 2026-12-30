<?php

declare(strict_types=1);

namespace App\Modules\System;

use App\Models\User;
use App\Modules\System\Audit\AuditLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Gives and takes the right over the whole installation. Somebody always keeps it.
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
     * Call it inside a transaction before a person loses the right or the account.
     *
     * @throws ValidationException
     */
    public function ensureOneRemainsWithout(User $leaving): void
    {
        $ids = $this->active()->orderBy('id')->lockForUpdate()->pluck('id');

        if ($ids->contains($leaving->id) && $ids->count() === 1) {
            throw ValidationException::withMessages(['isAdministrator' => __('The installation needs at least one administrator.')]);
        }
    }

    /** @return Builder<User> */
    public function active(): Builder
    {
        return User::query()->where('is_administrator', true)->whereNull('invited_at')->whereNull('directory_disabled_at');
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
