<?php

declare(strict_types=1);

namespace App\Actions\Fortify;

use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Laravel\Fortify\Contracts\UpdatesUserProfileInformation;

final class UpdateUserProfileInformation implements UpdatesUserProfileInformation
{
    /** @param  array<string, mixed>  $input */
    public function update(User $user, array $input): void
    {
        $changesEmail = ($input['email'] ?? null) !== $user->email;

        $validated = Validator::make($input, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users')->ignore($user->id)],
            'locale' => ['sometimes', Rule::in(['en', 'sk'])],
            'current_password' => [Rule::requiredIf($changesEmail), Rule::excludeIf(! $changesEmail), 'string', 'current_password:web'],
        ], attributes: ['name' => __('fields.name.self')])->validate();

        unset($validated['current_password']);

        if ($changesEmail) {
            $validated['email_verified_at'] = null;
        }

        $user->forceFill($validated)->save();
    }
}
