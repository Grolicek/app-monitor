<?php

declare(strict_types=1);

namespace App\Modules\Ingest\Reading;

use Carbon\CarbonImmutable;
use Throwable;

/**
 * Typed and bounded access to one untrusted JSON object. A value of the wrong type reads as missing.
 */
final readonly class Fields
{
    private const string ISO_MOMENT = '/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}(:\d{2}(\.\d{1,9})?)?(Z|[+-]\d{2}:?\d{2})?$/';

    private const int SMALLEST_EPOCH = 946_684_800;

    private const int LARGEST_EPOCH = 4_102_444_800;

    /**
     * @param  array<array-key, mixed>  $values
     */
    public function __construct(private array $values) {}

    public static function from(mixed $value): self
    {
        return new self(is_array($value) ? $value : []);
    }

    public function has(string $key): bool
    {
        return isset($this->values[$key]);
    }

    public function text(string $key, int $maximumLength = 255): ?string
    {
        $value = $this->values[$key] ?? null;

        if (is_int($value) || is_float($value)) {
            $value = (string) $value;
        }

        if (! is_string($value)) {
            return null;
        }

        $value = trim(str_replace("\0", '', $value));

        if ($value === '') {
            return null;
        }

        return self::shorten($value, $maximumLength);
    }

    public static function shorten(string $value, int $maximumLength): string
    {
        if (strlen($value) <= $maximumLength) {
            return $value;
        }

        return mb_substr($value, 0, $maximumLength, 'UTF-8');
    }

    public function integer(string $key, int $minimum = 0, int $maximum = 2_147_483_647): ?int
    {
        $number = $this->number($key, $minimum, $maximum);

        return $number === null ? null : (int) $number;
    }

    public function number(string $key, float $minimum, float $maximum): ?float
    {
        $value = $this->values[$key] ?? null;

        if (! is_int($value) && ! is_float($value) && ! (is_string($value) && is_numeric($value))) {
            return null;
        }

        $number = (float) $value;

        return is_finite($number) ? max($minimum, min($maximum, $number)) : null;
    }

    public function boolean(string $key): ?bool
    {
        $value = $this->values[$key] ?? null;

        return is_bool($value) ? $value : null;
    }

    /**
     * @return array<array-key, mixed>
     */
    public function list(string $key): array
    {
        $value = $this->values[$key] ?? null;

        return is_array($value) ? $value : [];
    }

    public function moment(string $key): ?CarbonImmutable
    {
        $value = $this->values[$key] ?? null;

        if (is_int($value) || is_float($value)) {
            return self::isPlausible($value) ? CarbonImmutable::createFromTimestampUTC($value) : null;
        }

        if (! is_string($value) || preg_match(self::ISO_MOMENT, $value) !== 1) {
            return null;
        }

        try {
            $moment = CarbonImmutable::parse($value, 'UTC')->utc();
        } catch (Throwable) {
            return null;
        }

        return self::isPlausible($moment->getTimestamp()) ? $moment : null;
    }

    /**
     * Read a moment and pull a value from the future back to the present.
     */
    public function pastMoment(string $key): ?CarbonImmutable
    {
        $moment = $this->moment($key);

        return $moment?->isFuture() ? CarbonImmutable::now('UTC') : $moment;
    }

    /**
     * The database refuses years that a client can write, such as the year zero.
     */
    private static function isPlausible(int|float $epoch): bool
    {
        return $epoch >= self::SMALLEST_EPOCH && $epoch < self::LARGEST_EPOCH;
    }
}
