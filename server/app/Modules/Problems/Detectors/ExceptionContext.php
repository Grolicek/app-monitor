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
            'message' => $payload['message'] ?? null,
            'exceptionClass' => $payload['exceptionClass'] ?? $payload['class'] ?? null,
            'file' => $payload['file'] ?? null,
            'line' => $payload['line'] ?? null,
            'trace' => $payload['trace'] ?? null,
        ], fn (mixed $value): bool => $value !== null && $value !== '');
    }
}
