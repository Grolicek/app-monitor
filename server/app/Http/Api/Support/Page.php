<?php

declare(strict_types=1);

namespace App\Http\Api\Support;

/**
 * @template T
 */
final readonly class Page
{
    /** @param  list<T>  $rows */
    public function __construct(public array $rows, public ?string $nextCursor) {}

    /**
     * Cut a result that was read with one row more than the page holds.
     *
     * @template TRow
     *
     * @param  list<TRow>  $rows
     * @param  callable(TRow): string  $cursor
     * @return self<TRow>
     */
    public static function cut(array $rows, int $size, callable $cursor): self
    {
        if (count($rows) <= $size) {
            return new self($rows, null);
        }

        $visible = array_slice($rows, 0, $size);

        return new self($visible, $cursor($visible[$size - 1]));
    }
}
