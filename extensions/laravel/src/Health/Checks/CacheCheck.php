<?php

declare(strict_types=1);

namespace Monitor\Laravel\Health\Checks;

use Illuminate\Contracts\Cache\Repository as Cache;
use Monitor\Laravel\Health\HealthCheck;
use Monitor\Laravel\Health\HealthResult;
use Throwable;

final readonly class CacheCheck implements HealthCheck
{
    private const int KEEP_SECONDS = 30;

    public function __construct(private Cache $cache) {}

    public function name(): string
    {
        return 'cache:responseTime';
    }

    public function run(): HealthResult
    {
        $value = bin2hex(random_bytes(8));
        $key = "monitor:check:{$value}";
        $startedAt = hrtime(true);

        try {
            $this->cache->put($key, $value, self::KEEP_SECONDS);
            $isKept = $this->cache->get($key) === $value;
            $this->cache->forget($key);
        } catch (Throwable) {
            return HealthResult::fail('The cache does not answer.');
        }

        return $isKept
            ? HealthResult::pass(round((hrtime(true) - $startedAt) / 1_000_000, 1), 'ms')
            : HealthResult::fail('The cache does not keep values.');
    }
}
