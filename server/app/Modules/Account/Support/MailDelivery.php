<?php

declare(strict_types=1);

namespace App\Modules\Account\Support;

final class MailDelivery
{
    private const array MAILERS_THAT_SEND_NOTHING = ['', 'log', 'array'];

    public static function isConfigured(): bool
    {
        return ! in_array((string) config('mail.default'), self::MAILERS_THAT_SEND_NOTHING, true);
    }
}
