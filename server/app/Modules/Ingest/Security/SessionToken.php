<?php

declare(strict_types=1);

namespace App\Modules\Ingest\Security;

use App\Models\Environment;
use Carbon\CarbonImmutable;

/**
 * Signed short lived token that needs no storage. The signature covers the hash of the environment token, so a new
 * environment token ends every session at once.
 */
final readonly class SessionToken
{
    private const string FORMAT = '/^session\.(\d{1,18})\.(\d{1,12})\.([0-9a-f]{64})$/';

    public function __construct(private EnvironmentDirectory $environments) {}

    public function issue(Environment $environment, int $lifetimeSeconds): string
    {
        $id = $environment->id;
        $expiresAt = CarbonImmutable::now()->getTimestamp() + $lifetimeSeconds;

        return "session.{$id}.{$expiresAt}.{$this->signature($environment, $expiresAt)}";
    }

    public function resolve(string $token): ?Environment
    {
        if (preg_match(self::FORMAT, $token, $parts) !== 1) {
            return null;
        }

        $expiresAt = (int) $parts[2];

        if ($expiresAt <= CarbonImmutable::now()->getTimestamp()) {
            return null;
        }

        $environment = $this->environments->byId((int) $parts[1]);

        if ($environment === null || ! hash_equals($this->signature($environment, $expiresAt), $parts[3])) {
            return null;
        }

        return $environment;
    }

    private function signature(Environment $environment, int $expiresAt): string
    {
        return hash_hmac('sha256', "ingest-session|{$environment->id}|{$expiresAt}|{$environment->token_hash}", (string) config('app.key'));
    }
}
