<?php

declare(strict_types=1);

namespace App\Actions\Fortify;

use App\Models\User;
use App\Modules\Account\Actions\PasswordLink;
use App\Modules\Account\Actions\ProvenAddress;
use App\Modules\Account\Notifications\PasswordChangedNotification;
use App\Modules\Account\Sessions\AccountSessions;
use App\Modules\Account\Support\PasswordPolicy;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\ResetsUserPasswords;

final readonly class ResetUserPassword implements ResetsUserPasswords
{
    public function __construct(private ProvenAddress $address, private AccountSessions $sessions) {}

    /** @param  array<string, mixed>  $input */
    public function reset(User $user, array $input): void
    {
        if (! PasswordPolicy::allows($user)) {
            throw ValidationException::withMessages(['email' => __('This person signs in without a password of this server.')]);
        }

        Validator::make($input, ['password' => PasswordRules::forNewPassword()])->validate();

        $user->forceFill([
            'password' => $input['password'],
            'pending_email' => null,
        ]);
        if (PasswordLink::provesAddress($user)) {
            $this->address->record($user);
        } else {
            $user->save();
        }

        $this->sessions->endAll($user);
        PasswordChangedNotification::tell($user);
    }
}
