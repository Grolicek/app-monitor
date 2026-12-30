<?php

declare(strict_types=1);

namespace App\Actions\Fortify;

use App\Models\User;
use App\Modules\Account\Notifications\PasswordChangedNotification;
use App\Modules\Account\Sessions\AccountSessions;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\UpdatesUserPasswords;

final readonly class UpdateUserPassword implements UpdatesUserPasswords
{
    public function __construct(private AccountSessions $sessions) {}

    /** @param  array<string, mixed>  $input */
    public function update(User $user, array $input): void
    {
        if (! $user->hasLocalPassword()) {
            throw ValidationException::withMessages(['current_password' => __('The password of this account is changed where the account comes from.')]);
        }

        Validator::make($input, [
            'current_password' => ['required', 'string', 'current_password:web'],
            'password' => PasswordRules::forNewPassword(),
        ])->validate();

        $user->forceFill(['password' => $input['password'], 'pending_email' => null])->save();
        $this->sessions->endAll($user, exceptId: session()->getId());
        PasswordChangedNotification::tell($user);
    }
}
