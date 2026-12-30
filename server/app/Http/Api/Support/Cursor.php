<?php

declare(strict_types=1);

namespace App\Http\Api\Support;

use Illuminate\Validation\ValidationException;

/**
 * Opaque position in a list. It holds the sort values of the last row that was sent.
 */
final class Cursor
{
    /** @param  non-empty-list<int|string>  $values */
    public static function encode(array $values): string
    {
        return rtrim(strtr(base64_encode((string) json_encode($values)), '+/', '-_'), '=');
    }

    /**
     * @param  non-empty-list<string>  $patterns  One regular expression per expected value.
     * @return list<string>|null
     */
    public static function decode(mixed $cursor, array $patterns): ?array
    {
        if ($cursor === null || $cursor === '') {
            return null;
        }

        $values = is_string($cursor) ? json_decode((string) base64_decode(strtr($cursor, '-_', '+/'), true), true) : null;

        if (! is_array($values) || ! array_is_list($values) || count($values) !== count($patterns)) {
            throw self::invalid();
        }

        foreach ($patterns as $index => $pattern) {
            if (! is_scalar($values[$index]) || preg_match($pattern, (string) $values[$index]) !== 1) {
                throw self::invalid();
            }
        }

        return array_map(strval(...), $values);
    }

    private static function invalid(): ValidationException
    {
        return ValidationException::withMessages(['cursor' => __('The cursor is not valid.')]);
    }
}
