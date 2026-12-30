<?php

declare(strict_types=1);

namespace Monitor\Laravel\Recording;

/**
 * The request, job, task or command that is running right now.
 */
final class Execution
{
    public readonly float $startedAt;

    public int $exceptions = 0;

    public string $exceptionMessage = '';

    private ?string $traceId;

    public function __construct(
        public readonly string $source = 'request',
        public readonly string $preview = '',
        ?string $traceId = null,
    ) {
        $this->startedAt = microtime(true);
        $this->traceId = $traceId;
    }

    public function traceId(): string
    {
        return $this->traceId ??= self::uuid();
    }

    public function elapsedMicroseconds(): int
    {
        return max(0, (int) round((microtime(true) - $this->startedAt) * 1_000_000));
    }

    private static function uuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr(ord($bytes[6]) & 0x0F | 0x40);
        $bytes[8] = chr(ord($bytes[8]) & 0x3F | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
