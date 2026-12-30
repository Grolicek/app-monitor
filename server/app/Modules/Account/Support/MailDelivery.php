<?php

declare(strict_types=1);

namespace App\Modules\Account\Support;

use App\Modules\Mail\Graph\GraphSettings;

final class MailDelivery
{
    private const array MAILERS_THAT_SEND_NOTHING = ['', 'log', 'array'];

    public static function isConfigured(?string $mailer = null): bool
    {
        $mailer ??= (string) config('mail.default');

        if (in_array($mailer, self::MAILERS_THAT_SEND_NOTHING, true)) {
            return false;
        }

        return (GraphSettings::ofMailer($mailer)?->missing() ?? []) === [];
    }
}
