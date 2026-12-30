<?php

declare(strict_types=1);

namespace App\Modules\Account\Oidc;

use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use SensitiveParameter;
use Throwable;

final readonly class IdTokenVerifier
{
    private const int CLOCK_SKEW_SECONDS = 60;

    private const array ASYMMETRIC_KEY_TYPES = ['RSA', 'EC', 'OKP'];

    public function __construct(private OidcSettings $settings, private OidcDiscovery $discovery) {}

    /** @return array<string, mixed> */
    public function verify(#[SensitiveParameter] string $token, string $expectedNonce): array
    {
        $claims = $this->decode($token, $this->keyFor($token));
        $audience = (array) ($claims['aud'] ?? []);

        $this->require(($claims['iss'] ?? null) === $this->discovery->issuer(), 'issuer');
        $this->require(in_array($this->settings->clientId, $audience, true), 'audience');
        $this->require(count($audience) === 1 || isset($claims['azp']), 'authorized party');
        $this->require(! isset($claims['azp']) || $claims['azp'] === $this->settings->clientId, 'authorized party');
        $this->require(is_numeric($claims['exp'] ?? null), 'expiry');
        $this->require(is_numeric($claims['iat'] ?? null), 'issue time');
        $this->require(is_string($claims['sub'] ?? null) && $claims['sub'] !== '', 'subject');
        $this->require($expectedNonce !== '' && hash_equals($expectedNonce, (string) ($claims['nonce'] ?? '')), 'nonce');

        return $claims;
    }

    /** @return array<string, mixed> */
    private function decode(#[SensitiveParameter] string $token, Key $key): array
    {
        $previousLeeway = JWT::$leeway;
        JWT::$leeway = self::CLOCK_SKEW_SECONDS;

        try {
            return json_decode((string) json_encode(JWT::decode($token, $key)), true);
        } catch (Throwable) {
            throw new OidcException('The identity token could not be verified');
        } finally {
            JWT::$leeway = $previousLeeway;
        }
    }

    private function keyFor(#[SensitiveParameter] string $token): Key
    {
        $keyId = $this->keyIdOf($token);
        $key = $this->findKey($keyId);

        if ($key === null && $this->discovery->refreshKeys()) {
            $key = $this->findKey($keyId);
        }

        return $key ?? throw new OidcException('The identity token uses an unknown key');
    }

    private function findKey(?string $keyId): ?Key
    {
        $candidates = array_values(array_filter(
            (array) ($this->discovery->keys()['keys'] ?? []),
            fn (mixed $key): bool => is_array($key)
                && in_array($key['kty'] ?? null, self::ASYMMETRIC_KEY_TYPES, true)
                && ($key['use'] ?? 'sig') === 'sig'
                && ($keyId === null || ($key['kid'] ?? null) === $keyId),
        ));

        if (count($candidates) !== 1) {
            return null;
        }

        return JWK::parseKey($candidates[0], 'RS256');
    }

    private function keyIdOf(#[SensitiveParameter] string $token): ?string
    {
        $header = json_decode(JWT::urlsafeB64Decode(explode('.', $token)[0]), true);

        return is_array($header) && is_string($header['kid'] ?? null) ? $header['kid'] : null;
    }

    private function require(bool $condition, string $claim): void
    {
        if (! $condition) {
            throw new OidcException("The identity token has a wrong {$claim}");
        }
    }
}
