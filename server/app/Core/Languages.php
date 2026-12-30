<?php

declare(strict_types=1);

namespace App\Core;

use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\In;

/**
 * The languages of this server. The interface reads the same list.
 */
final class Languages
{
    private const string LIST = 'languages.json';

    /** @var non-empty-array<string, array{name: string, format: string, readers: list<string>}>|null */
    private static ?array $languages = null;

    /** @return non-empty-list<string> */
    public static function codes(): array
    {
        return array_keys(self::all());
    }

    public static function has(mixed $code): bool
    {
        return is_string($code) && array_key_exists($code, self::all());
    }

    public static function rule(): In
    {
        return Rule::in(self::codes());
    }

    /**
     * The first language somebody asks for that exists here, or the one of the server.
     *
     * @param  array<array-key, string>  $wanted
     */
    public static function bestFor(array $wanted): string
    {
        $found = self::closest($wanted);

        if ($found !== null) {
            return $found;
        }

        $default = config('monitor.defaults.locale');

        return self::has($default) ? $default : self::codes()[0];
    }

    /**
     * The first language somebody asks for that exists here.
     *
     * @param  array<array-key, string>  $wanted
     */
    public static function closest(array $wanted): ?string
    {
        foreach ($wanted as $tag) {
            $found = self::matching(strtolower(str_replace('_', '-', $tag)));

            if ($found !== null) {
                return $found;
            }
        }

        return null;
    }

    private static function matching(string $tag): ?string
    {
        $base = explode('-', $tag)[0];

        foreach ([$tag, $base] as $candidate) {
            foreach (self::all() as $code => $language) {
                if (strtolower($code) === $candidate || in_array($candidate, $language['readers'], true)) {
                    return $code;
                }
            }
        }

        return null;
    }

    /** @return non-empty-array<string, array{name: string, format: string, readers: list<string>}> */
    private static function all(): array
    {
        return self::$languages ??= json_decode((string) file_get_contents(resource_path(self::LIST)), true, flags: JSON_THROW_ON_ERROR);
    }
}
