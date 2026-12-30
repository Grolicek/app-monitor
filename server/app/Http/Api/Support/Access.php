<?php

declare(strict_types=1);

namespace App\Http\Api\Support;

use App\Core\Enums\MemberRole;
use App\Models\Membership;
use Illuminate\Http\Request;

final class Access
{
    private const string ATTRIBUTE = 'monitor.membership';

    public static function grant(Request $request, Membership $membership): void
    {
        $request->attributes->set(self::ATTRIBUTE, $membership);
    }

    public static function role(Request $request): MemberRole
    {
        $membership = $request->attributes->get(self::ATTRIBUTE);
        abort_unless($membership instanceof Membership, 404);

        return $membership->role;
    }
}
