<?php

declare(strict_types=1);

namespace App\Modules\Account\Support;

use App\Models\User;

/** Who may sign in with a password that is stored here. */
final class PasswordPolicy
{
    public static function isOpenToEverybody(): bool
    {
        return (bool) config('monitor.security.allows_password_sign_in', true);
    }

    /**
     * Administrators keep their password in any case, so a failing directory or provider locks nobody out for good.
     */
    public static function allows(User $user): bool
    {
        return $user->hasLocalPassword() && (self::isOpenToEverybody() || $user->is_administrator);
    }
}
