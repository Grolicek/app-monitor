<?php

declare(strict_types=1);

namespace App\Modules\Ingest\Security;

use App\Models\Environment;
use Illuminate\Contracts\Cache\Repository;

/**
 * Finds the environment behind a machine request with a short cache.
 */
final readonly class EnvironmentDirectory
{
    private const int CACHE_SECONDS = 30;

    public function __construct(private Repository $cache) {}

    public function byToken(string $token): ?Environment
    {
        return $this->find('token_hash', Environment::hashToken($token));
    }

    public function byId(int $id): ?Environment
    {
        return $this->find('id', (string) $id);
    }

    public function forget(Environment $environment): void
    {
        $hashes = array_unique([$environment->getRawOriginal('token_hash'), $environment->getAttributes()['token_hash'] ?? null]);

        $this->cache->forget($this->key('id', (string) $environment->getKey()));

        foreach (array_filter($hashes) as $hash) {
            $this->cache->forget($this->key('token_hash', $hash));
        }
    }

    private function find(string $column, string $value): ?Environment
    {
        $key = $this->key($column, $value);
        $attributes = $this->cache->get($key);

        if (is_array($attributes)) {
            return (new Environment)->newFromBuilder($attributes);
        }

        $environment = Environment::query()->firstWhere($column, $value);

        if ($environment !== null) {
            $this->cache->put($key, $environment->getRawOriginal(), self::CACHE_SECONDS);
        }

        return $environment;
    }

    private function key(string $column, string $value): string
    {
        return "ingest.environment.{$column}.{$value}";
    }
}
