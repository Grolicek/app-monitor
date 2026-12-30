<?php

declare(strict_types=1);

namespace Monitor\Laravel\Reactions;

use Illuminate\Http\Request;

final readonly class Signature
{
    public const int TOLERANCE_SECONDS = 300;

    public function __construct(#[\SensitiveParameter] private string $secret) {}

    public function matches(Request $request): bool
    {
        $timestamp = (string) $request->headers->get('X-Monitor-Timestamp');
        $signature = (string) $request->headers->get('X-Monitor-Signature');

        if ($this->secret === '' || preg_match('/^\d{1,12}$/', $timestamp) !== 1) {
            return false;
        }

        $expected = hash_hmac('sha256', "{$timestamp}.{$request->getContent()}", $this->secret);

        return hash_equals($expected, strtolower($signature))
            && abs(time() - (int) $timestamp) <= self::TOLERANCE_SECONDS;
    }
}
