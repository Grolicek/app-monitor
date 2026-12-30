<?php

declare(strict_types=1);

namespace App\Modules\Ingest\Http;

use Illuminate\Contracts\Debug\ShouldntReport;
use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * An answer the official agent understands. With stop it discards data and signs in again after refresh_in seconds.
 */
final class IntakeRefused extends RuntimeException implements ShouldntReport
{
    private const int INVALID_TOKEN_RETRY_SECONDS = 300;

    private const int EXPIRED_SESSION_RETRY_SECONDS = 5;

    private function __construct(
        string $message,
        private readonly int $status,
        private readonly bool $stop = false,
        private readonly ?int $refreshIn = null,
    ) {
        parent::__construct($message);
    }

    public static function invalidToken(): self
    {
        return new self('The environment token is not valid.', 401, true, self::INVALID_TOKEN_RETRY_SECONDS);
    }

    public static function expiredSession(): self
    {
        return new self('The session is not valid. Sign in again.', 401, true, self::EXPIRED_SESSION_RETRY_SECONDS);
    }

    public static function tooManyRequests(int $retryAfter): self
    {
        return new self('This environment sends too many requests.', 429, true, max(1, $retryAfter));
    }

    public static function tooLarge(): self
    {
        return new self('The body is too large.', 413);
    }

    public static function malformed(): self
    {
        return new self('The body is not a valid JSON object.', 400);
    }

    public static function unsupportedEncoding(): self
    {
        return new self('Only gzip is supported as a content encoding.', 415);
    }

    public function render(): JsonResponse
    {
        $body = ['message' => $this->getMessage(), 'stop' => $this->stop];

        if ($this->refreshIn !== null) {
            $body['refresh_in'] = $this->refreshIn;
        }

        $headers = $this->status === 429 ? ['Retry-After' => (string) $this->refreshIn] : [];

        return new JsonResponse($body, $this->status, $headers);
    }
}
