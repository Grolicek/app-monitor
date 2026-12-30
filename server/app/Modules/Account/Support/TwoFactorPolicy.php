<?php

declare(strict_types=1);

namespace App\Modules\Account\Support;

use App\Core\Enums\AccountSource;
use App\Core\Enums\MemberRole;
use App\Models\User;

final class TwoFactorPolicy
{
    private const string OWNERS = 'owners';

    private const string EVERYONE = 'everyone';

    /**
     * Whoever signs in only through the identity provider has the second factor there.
     */
    public static function isMissingFor(User $user): bool
    {
        $required = config('monitor.security.requires_two_factor');

        if (! in_array($required, [self::OWNERS, self::EVERYONE], true)) {
            return false;
        }

        if ($user->source === AccountSource::Sso || $user->hasEnabledTwoFactorAuthentication()) {
            return false;
        }

        return $required === self::EVERYONE
            || $user->is_administrator
            || $user->activeMemberships()->where('role', MemberRole::Owner)->exists();
    }
}
