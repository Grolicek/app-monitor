<?php

declare(strict_types=1);

namespace Monitor\Laravel\Support;

use BackedEnum;
use DateTimeInterface;
use Stringable;

/**
 * Turns the attributes of an event into plain values, so that no model or service stays in memory.
 */
final class Attributes
{
    private const int MAXIMUM_ENTRIES = 50;

    private const int MAXIMUM_DEPTH = 4;

    private const int LONGEST_TEXT = 2_000;

    /**
     * @param  array<array-key, mixed>  $attributes
     * @return array<array-key, mixed>
     */
    public static function plain(array $attributes, int $depth = 1): array
    {
        return array_map(
            static fn (mixed $value): mixed => self::value($value, $depth),
            array_slice($attributes, 0, self::MAXIMUM_ENTRIES, true),
        );
    }

    private static function value(mixed $value, int $depth): mixed
    {
        return match (true) {
            is_string($value) => mb_strcut($value, 0, self::LONGEST_TEXT),
            $value === null, is_scalar($value) => $value,
            is_array($value) => $depth < self::MAXIMUM_DEPTH ? self::plain($value, $depth + 1) : '[array]',
            $value instanceof BackedEnum => $value->value,
            $value instanceof DateTimeInterface => $value->format(DateTimeInterface::ATOM),
            $value instanceof Stringable && ! method_exists($value, 'jsonSerialize') => self::value((string) $value, $depth),
            default => '['.get_debug_type($value).']',
        };
    }
}
