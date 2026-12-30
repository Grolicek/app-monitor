<?php

declare(strict_types=1);

namespace App\Modules\Account\Support;

use App\Core\Enums\AccountSource;
use App\Models\User;

/** Where people change a password that this server does not keep. */
final readonly class PasswordPlace
{
    private const array KNOWN_PROVIDERS = [
        'login.microsoftonline.com' => 'https://passwordreset.microsoftonline.com',
        'accounts.google.com' => 'https://accounts.google.com/signin/recovery',
    ];

    private function __construct(public string $label, public ?string $url) {}

    public static function directory(): self
    {
        return new self((string) config('monitor.directory.label'), self::address(config('monitor.directory.password_url')));
    }

    public static function provider(): self
    {
        $host = strtolower((string) parse_url((string) config('services.oidc.issuer'), PHP_URL_HOST));

        return new self(
            (string) config('services.oidc.label'),
            self::address(config('services.oidc.password_url')) ?? self::KNOWN_PROVIDERS[$host] ?? null,
        );
    }

    public static function of(User $user): ?self
    {
        return match ($user->source) {
            AccountSource::Directory => self::directory(),
            AccountSource::Sso => self::provider(),
            AccountSource::Local => null,
        };
    }

    private static function address(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
