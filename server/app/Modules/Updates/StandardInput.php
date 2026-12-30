<?php

declare(strict_types=1);

namespace App\Modules\Updates;

use RuntimeException;

/**
 * Reads one JSON object, and never more than a report of the updater can need.
 */
final readonly class StandardInput
{
    private const int LONGEST_BYTES = 262_144;

    public function __construct(private string $source = 'php://stdin') {}

    /**
     * @return array<mixed>|null Null when the text is too long or holds no object.
     */
    public function json(): ?array
    {
        $stream = fopen($this->source, 'rb');

        if ($stream === false) {
            throw new RuntimeException('The input cannot be opened.');
        }

        $text = (string) stream_get_contents($stream, self::LONGEST_BYTES + 1);
        fclose($stream);

        if (strlen($text) > self::LONGEST_BYTES) {
            return null;
        }

        $value = json_decode($text, true, 8, JSON_INVALID_UTF8_SUBSTITUTE);

        return is_array($value) ? $value : null;
    }
}
