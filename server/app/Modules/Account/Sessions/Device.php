<?php

declare(strict_types=1);

namespace App\Modules\Account\Sessions;

/** The browser and the system behind a user agent, as far as a person needs them to recognise a device. */
final readonly class Device
{
    /** The order matters, because most browsers also carry the names of others. */
    private const array BROWSERS = [
        'Edge' => '/\bEdg(e|A|iOS)?\//', 'Opera' => '/\bOPR\//', 'Samsung Internet' => '/\bSamsungBrowser\//',
        'Firefox' => '/\b(Firefox|FxiOS)\//', 'Chrome' => '/\b(Chrome|CriOS)\//', 'Safari' => '/\bVersion\/.*Safari\//',
    ];

    private const array SYSTEMS = [
        'iOS' => '/\b(iPhone|iPad|iPod)\b/', 'Android' => '/\bAndroid\b/', 'Windows' => '/\bWindows\b/',
        'macOS' => '/\bMac(intosh| OS X)\b/', 'ChromeOS' => '/\bCrOS\b/', 'Linux' => '/\bLinux\b/',
    ];

    private function __construct(public ?string $browser, public ?string $system) {}

    public static function of(?string $userAgent): self
    {
        return new self(self::name(self::BROWSERS, (string) $userAgent), self::name(self::SYSTEMS, (string) $userAgent));
    }

    /** @param  array<string, string>  $patterns */
    private static function name(array $patterns, string $userAgent): ?string
    {
        return array_find_key($patterns, fn (string $pattern): bool => preg_match($pattern, $userAgent) === 1);
    }
}
