<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Core\Http\HostResolver;

final class FixedHostResolver implements HostResolver
{
    private const string PUBLIC_ADDRESS = '93.184.215.14';

    /**
     * @param  array<string, list<string>>  $addresses
     */
    public function __construct(private readonly array $addresses = []) {}

    public function resolve(string $host): array
    {
        return $this->addresses[$host] ?? ($host === 'localhost' ? ['127.0.0.1'] : [self::PUBLIC_ADDRESS]);
    }
}
