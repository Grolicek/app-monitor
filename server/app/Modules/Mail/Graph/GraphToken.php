<?php

declare(strict_types=1);

namespace App\Modules\Mail\Graph;

use Illuminate\Contracts\Cache\Repository;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\Encryption\StringEncrypter;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Response;

final readonly class GraphToken
{
    private const int CONNECT_SECONDS = 5;

    private const int TIMEOUT_SECONDS = 10;

    private const int RENEW_BEFORE_END_SECONDS = 300;

    public function __construct(
        private Factory $http,
        private Repository $cache,
        private StringEncrypter $encrypter,
    ) {}

    /**
     * @throws GraphFailure
     */
    public function get(GraphSettings $settings): string
    {
        return $this->remembered($settings) ?? $this->request($settings);
    }

    public function forget(GraphSettings $settings): void
    {
        $this->cache->forget($this->key($settings));
    }

    private function remembered(GraphSettings $settings): ?string
    {
        $encrypted = $this->cache->get($this->key($settings));

        if (! is_string($encrypted)) {
            return null;
        }

        try {
            return $this->encrypter->decryptString($encrypted);
        } catch (DecryptException) {
            return null;
        }
    }

    private function request(GraphSettings $settings): string
    {
        $proof = $settings->usesCertificate()
            ? ['client_assertion_type' => ClientAssertion::TYPE, 'client_assertion' => ClientAssertion::create($settings)]
            : ['client_secret' => $settings->clientSecret];

        try {
            $response = $this->http
                ->asForm()
                ->acceptJson()
                ->withoutRedirecting()
                ->connectTimeout(self::CONNECT_SECONDS)
                ->timeout(self::TIMEOUT_SECONDS)
                ->post($settings->tokenUrl(), [
                    'grant_type' => 'client_credentials',
                    'client_id' => $settings->clientId,
                    'scope' => "{$settings->graphUrl}/.default",
                    ...$proof,
                ]);
        } catch (ConnectionException) {
            throw GraphFailure::unreachable();
        }

        $token = $response->json('access_token');

        if (! $response->successful() || ! is_string($token) || $token === '') {
            throw $this->failureOf($response);
        }

        $this->remember($settings, $token, (int) $response->json('expires_in'));

        return $token;
    }

    private function remember(GraphSettings $settings, string $token, int $validSeconds): void
    {
        $seconds = $validSeconds - self::RENEW_BEFORE_END_SECONDS;

        if ($seconds > 0) {
            $this->cache->put($this->key($settings), $this->encrypter->encryptString($token), $seconds);
        }
    }

    private function failureOf(Response $response): GraphFailure
    {
        if ($response->status() === 429) {
            return GraphFailure::throttled();
        }

        if ($response->serverError()) {
            return GraphFailure::unavailable();
        }

        $code = $response->json('error_codes.0');

        return GraphFailure::signInRefused(is_int($code) ? $code : null);
    }

    /**
     * A changed credential leads to a different key, so a token never outlives the settings it was made for.
     */
    private function key(GraphSettings $settings): string
    {
        return 'mail:graph:'.hash_hmac('sha256', serialize($settings), (string) config('app.key'));
    }
}
