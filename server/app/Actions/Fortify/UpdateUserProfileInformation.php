<?php

declare(strict_types=1);

namespace App\Actions\Fortify;

use App\Models\User;
use App\Modules\Account\Actions\EmailConfirmation;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Laravel\Fortify\Contracts\UpdatesUserProfileInformation;

final readonly class UpdateUserProfileInformation implements UpdatesUserProfileInformation
{
    public function __construct(private EmailConfirmation $confirmation) {}

    /** @param  array<string, mixed>  $input */
    public function update(User $user, array $input): void
    {
        if (is_string($input['email'] ?? null)) {
            $input['email'] = mb_strtolower($input['email']);
        }

        $changesEmail = ($input['email'] ?? null) !== $user->email;
        $validated = Validator::make($input, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users')->ignore($user->id)],
            'locale' => ['sometimes', Rule::in(['en', 'sk'])],
            'current_password' => [Rule::requiredIf($changesEmail), Rule::excludeIf(! $changesEmail), 'string', 'current_password:web'],
        ], attributes: ['name' => __('fields.name.self')])->validate();

        if ($changesEmail) {
            $this->confirmation->requestChange($user, $validated['email']);
        }

        $user->forceFill(Arr::only($validated, ['name', 'locale']))->save();
    }
}
