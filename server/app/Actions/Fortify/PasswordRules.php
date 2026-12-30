<?php

declare(strict_types=1);

namespace App\Actions\Fortify;

use Illuminate\Validation\Rules\Password;

final class PasswordRules
{
    private const int MINIMUM_LENGTH = 10;

    /** @return list<mixed> */
    public static function forNewPassword(): array
    {
        return ['required', 'string', 'max:200', Password::min(self::MINIMUM_LENGTH), 'confirmed'];
    }
}
