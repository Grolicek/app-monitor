<?php

declare(strict_types=1);

namespace App\Modules\System\Sections;

use App\Core\Contracts\DescribesFields;
use App\Core\Contracts\SystemSection;
use Illuminate\Validation\Rule;

final class SecuritySection implements DescribesFields, SystemSection
{
    public static function key(): string
    {
        return 'security';
    }

    public static function rules(): array
    {
        return [
            'allowsPasswordSignIn' => ['required', 'boolean'],
            'requiresTwoFactor' => ['required', Rule::in(['nobody', 'owners', 'everyone'])],
            'sessionMinutes' => ['required', 'integer', 'between:5,43200'],
            'allowsPrivateNetworks' => ['required', 'boolean'],
        ];
    }

    public static function fields(): array
    {
        return [
            'allowsPasswordSignIn' => ['default' => true],
            'requiresTwoFactor' => ['default' => 'nobody'],
            'sessionMinutes' => ['default' => 120],
            'allowsPrivateNetworks' => ['default' => true],
        ];
    }

    public static function configPaths(): array
    {
        return [
            'allowsPasswordSignIn' => 'monitor.security.allows_password_sign_in',
            'requiresTwoFactor' => 'monitor.security.requires_two_factor',
            'sessionMinutes' => 'session.lifetime',
            'allowsPrivateNetworks' => 'monitor.network.allow_private',
        ];
    }
}
