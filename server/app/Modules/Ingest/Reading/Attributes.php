<?php

declare(strict_types=1);

namespace App\Modules\Ingest\Reading;

/**
 * Cleans the free attributes that an application attaches to an event.
 */
final readonly class Attributes
{
    private const int MAXIMUM_ENTRIES = 50;

    private const int MAXIMUM_DEPTH = 3;

    private const array DROPPED_NAMES = ['ip', 'ip_address', 'ipaddress', 'headers', 'payload', 'body', 'email', 'phone'];

    public function __construct(private Redactor $redactor) {}

    /**
     * @param  array<array-key, mixed>  $attributes
     * @return array<array-key, mixed>
     */
    public function clean(array $attributes, int $depth = 1): array
    {
        $clean = [];

        foreach (array_slice($attributes, 0, self::MAXIMUM_ENTRIES, true) as $name => $value) {
            if (is_string($name)) {
                $name = Fields::shorten(str_replace("\0", '', $name), 100);

                if (in_array(strtolower($name), self::DROPPED_NAMES, true)) {
                    continue;
                }
            }

            $clean[$name] = $this->cleanValue($name, $value, $depth);
        }

        return $clean;
    }

    private function cleanValue(int|string $name, mixed $value, int $depth): mixed
    {
        if (is_string($name) && $this->redactor->isSensitiveName($name)) {
            return '[redacted]';
        }

        if (is_string($name) && strtolower($name) === 'user') {
            return is_scalar($value) ? $this->redactor->opaqueUser((string) $value) : null;
        }

        if (is_array($value)) {
            return $depth < self::MAXIMUM_DEPTH ? $this->clean($value, $depth + 1) : null;
        }

        if (is_float($value) && ! is_finite($value)) {
            return null;
        }

        return is_string($value) ? $this->redactor->text(str_replace("\0", '', $value), 1000) : $value;
    }
}
