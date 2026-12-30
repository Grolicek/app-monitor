<?php

declare(strict_types=1);

namespace App\Modules\Ingest\Reading;

use App\Modules\Ingest\Http\IntakeRefused;
use InflateContext;

/**
 * Turns a request body into an array without trusting its size, its compression or its structure.
 */
final class BodyDecoder
{
    private const int COMPRESSED_CHUNK_BYTES = 8192;

    private const int MAXIMUM_DEPTH = 32;

    private const int MAXIMUM_STRUCTURES = 200_000;

    private const int MAXIMUM_VALUES = 1_500_000;

    /**
     * @return array<string, mixed>
     */
    public function decode(string $body, string $encoding, int $maximumBytes): array
    {
        $json = match ($encoding) {
            '', 'identity' => $body,
            'gzip', 'x-gzip' => $this->inflate($body, $maximumBytes),
            default => throw IntakeRefused::unsupportedEncoding(),
        };

        if (strlen($json) > $maximumBytes || $this->needsTooMuchMemory($json)) {
            throw IntakeRefused::tooLarge();
        }

        $decoded = json_decode($json, true, self::MAXIMUM_DEPTH, JSON_INVALID_UTF8_SUBSTITUTE);

        return is_array($decoded) ? $decoded : throw IntakeRefused::malformed();
    }

    /**
     * Millions of tiny arrays fit into a small body and take many times its size once they are decoded.
     */
    private function needsTooMuchMemory(string $json): bool
    {
        return substr_count($json, '{') + substr_count($json, '[') > self::MAXIMUM_STRUCTURES
            || substr_count($json, ',') > self::MAXIMUM_VALUES;
    }

    private function inflate(string $compressed, int $maximumBytes): string
    {
        $context = inflate_init(ZLIB_ENCODING_GZIP);

        if (! $context instanceof InflateContext) {
            throw IntakeRefused::malformed();
        }

        $json = '';

        foreach (str_split($compressed, self::COMPRESSED_CHUNK_BYTES) as $chunk) {
            $part = @inflate_add($context, $chunk);

            if ($part === false) {
                throw IntakeRefused::malformed();
            }

            $json .= $part;

            if (strlen($json) > $maximumBytes) {
                throw IntakeRefused::tooLarge();
            }

            if (inflate_get_status($context) === ZLIB_STREAM_END) {
                return $json;
            }
        }

        throw IntakeRefused::malformed();
    }
}
