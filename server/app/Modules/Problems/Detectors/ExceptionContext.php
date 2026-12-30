<?php

declare(strict_types=1);

namespace App\Modules\Problems\Detectors;

final class ExceptionContext
{
    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public static function of(array $payload): array
    {
        return array_filter([
            'message' => self::text($payload['message'] ?? null),
            'exceptionClass' => self::text($payload['exceptionClass'] ?? null) ?? self::text($payload['class'] ?? null),
            'file' => self::text($payload['file'] ?? null),
            'line' => is_numeric($payload['line'] ?? null) ? (int) $payload['line'] : null,
            'trace' => is_array($payload['trace'] ?? null) ? $payload['trace'] : null,
        ], fn (mixed $value): bool => $value !== null);
    }

    private static function text(mixed $value): ?string
    {
        return is_scalar($value) && $value !== '' ? (string) $value : null;
    }
}
