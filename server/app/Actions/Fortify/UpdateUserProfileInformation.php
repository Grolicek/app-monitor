<?php

declare(strict_types=1);

namespace App\Actions\Fortify;

use App\Core\Languages;
use App\Models\User;
use App\Modules\Account\Actions\EmailConfirmation;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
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

        $this->ensureOwnValues($user, $input);
        $changesEmail = ($input['email'] ?? null) !== $user->email;
        $validated = Validator::make($input, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users')->ignore($user->id)],
            'locale' => ['sometimes', Languages::rule()],
            'current_password' => [Rule::requiredIf($changesEmail), Rule::excludeIf(! $changesEmail), 'string', 'current_password:web'],
        ], attributes: ['name' => __('fields.name.self')])->validate();

        if ($changesEmail) {
            $this->confirmation->requestChange($user, $validated['email']);
        }

        $user->forceFill(Arr::only($validated, ['name', 'locale']))->save();
    }

    /**
     * The directory or the identity provider decides about the name and the address of its people.
     *
     * @param  array<string, mixed>  $input
     */
    private function ensureOwnValues(User $user, array $input): void
    {
        if ($user->hasLocalPassword()) {
            return;
        }

        foreach (['name', 'email'] as $field) {
            if (($input[$field] ?? null) !== $user->getAttribute($field)) {
                throw ValidationException::withMessages([$field => __('This is changed where the account comes from.')]);
            }
        }
    }
}
