<?php

declare(strict_types=1);

namespace App\Modules\Account\Actions;

use App\Models\User;
use App\Modules\Account\Support\MailDelivery;
use App\Modules\Account\Support\PasswordPolicy;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;

/** Lets a person choose a new password. The link leaves by mail, and only a server without mail shows it. */
final class PasswordLink
{
    /**
     * @return array{isMailed: bool, url: string|null}
     *
     * @throws ValidationException
     */
    public function send(User $user): array
    {
        if ($user->isPending()) {
            throw ValidationException::withMessages(['source' => __('This person has not accepted the invitation yet. Send the invitation again.')]);
        }

        if (! PasswordPolicy::allows($user)) {
            throw ValidationException::withMessages(['source' => __('This person signs in without a password of this server.')]);
        }

        /** @var PasswordBroker $broker */
        $broker = Password::broker();
        $token = $broker->createToken($user);

        if (MailDelivery::isConfigured()) {
            $user->sendPasswordResetNotification($token);

            return ['isMailed' => true, 'url' => null];
        }

        self::tokenOf($user)->update(['is_handed_out' => true]);

        return ['isMailed' => false, 'url' => self::address($user, $token)];
    }

    public static function address(User $user, string $token): string
    {
        return rtrim((string) config('app.url'), '/')."/reset-password/{$token}?".http_build_query(['email' => $user->email]);
    }

    /**
     * A link that passed through the hands of an owner does not prove that the person reads the mailbox.
     */
    public static function provesAddress(User $user): bool
    {
        return self::tokenOf($user)->where('is_handed_out', true)->doesntExist();
    }

    private static function tokenOf(User $user): Builder
    {
        return DB::table('password_reset_tokens')->where('email', $user->email);
    }
}
