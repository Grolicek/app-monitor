<?php

declare(strict_types=1);

namespace App\Modules\Account\Actions;

use App\Models\Membership;
use Illuminate\Support\Facades\URL;

final class InvitationLinks
{
    private const int VALID_DAYS = 7;

    public function for(Membership $membership): string
    {
        $signedPath = URL::temporarySignedRoute(
            'invitations.show',
            now()->addDays(self::VALID_DAYS),
            ['membership' => $membership->id],
            absolute: false,
        );

        return url("/invitations/{$membership->id}").'?'.parse_url($signedPath, PHP_URL_QUERY);
    }
}
