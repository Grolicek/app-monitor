<?php

declare(strict_types=1);

namespace App\Modules\Setup\Suggestions;

/** What a directory says about itself before anybody signs in. */
final readonly class RootEntry
{
    private const int LONGEST_NAME = 500;

    private function __construct(public string $baseDn, public bool $isActiveDirectory) {}

    /**
     * @param  list<string>  $contexts
     */
    public static function from(?string $defaultContext, array $contexts): ?self
    {
        if ($defaultContext !== null && self::isName($defaultContext)) {
            return new self($defaultContext, true);
        }

        $names = array_values(array_filter($contexts, self::isName(...)));
        $baseDn = array_find($names, fn (string $name): bool => preg_match('/^(dc|o)=/i', $name) === 1) ?? $names[0] ?? null;

        return $baseDn === null ? null : new self($baseDn, false);
    }

    private static function isName(string $text): bool
    {
        return mb_check_encoding($text, 'UTF-8')
            && mb_strlen($text) <= self::LONGEST_NAME
            && preg_match('/^[a-z][a-z0-9.-]*=[^\p{C}]+$/iuD', $text) === 1;
    }
}
