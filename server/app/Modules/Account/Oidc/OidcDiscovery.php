<?php

declare(strict_types=1);

namespace App\Modules\Account\Oidc;

use Illuminate\Contracts\Cache\Repository;
use Illuminate\Http\Client\Factory;

final readonly class OidcDiscovery
{
    private const int CACHE_SECONDS = 3600;

    private const int TIMEOUT_SECONDS = 10;

    private const int REFRESH_PAUSE_SECONDS = 60;

    public function __construct(
        private OidcSettings $settings,
        private Factory $http,
        private Repository $cache,
    ) {}

    /** @return array<string, mixed> */
    public function document(): array
    {
        return $this->cache->remember($this->cacheKey('document'), self::CACHE_SECONDS, function (): array {
            $document = $this->fetch($this->settings->issuer.'/.well-known/openid-configuration');

            if (rtrim((string) ($document['issuer'] ?? ''), '/') !== $this->settings->issuer) {
                throw new OidcException('The discovery document names a different issuer');
            }

            return $document;
        });
    }

    public function issuer(): string
    {
        return (string) $this->document()['issuer'];
    }

    public function endpoint(string $name): string
    {
        $url = $this->document()[$name] ?? null;

        if (! is_string($url)) {
            throw new OidcException("The discovery document has no {$name}");
        }

        $this->ensureSecure($url);

        return $url;
    }

    /** @return array<string, mixed> */
    public function keys(): array
    {
        return $this->cache->remember(
            $this->cacheKey('keys'),
            self::CACHE_SECONDS,
            fn (): array => $this->fetch($this->endpoint('jwks_uri')),
        );
    }

    /**
     * Forget the keys after an unknown key id, at most once a minute.
     */
    public function refreshKeys(): bool
    {
        if (! $this->cache->add($this->cacheKey('refreshed'), true, self::REFRESH_PAUSE_SECONDS)) {
            return false;
        }

        return $this->cache->forget($this->cacheKey('keys'));
    }

    /** @return array<string, mixed> */
    private function fetch(string $url): array
    {
        $this->ensureSecure($url);
        $body = $this->http->timeout(self::TIMEOUT_SECONDS)->acceptJson()->get($url)->throw()->json();

        if (! is_array($body)) {
            throw new OidcException('The identity provider answered with something else than JSON');
        }

        return $body;
    }

    private function ensureSecure(string $url): void
    {
        $isLocalHost = in_array(parse_url($url, PHP_URL_HOST), ['localhost', '127.0.0.1'], true);

        if (parse_url($url, PHP_URL_SCHEME) !== 'https' && ! $isLocalHost) {
            throw new OidcException('The identity provider must be reached over HTTPS');
        }
    }

    private function cacheKey(string $part): string
    {
        return 'oidc:'.hash('sha256', $this->settings->issuer).":{$part}";
    }
}
