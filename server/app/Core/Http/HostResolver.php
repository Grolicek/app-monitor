<?php

declare(strict_types=1);

namespace App\Core\Http;

interface HostResolver
{
    /**
     * @return list<string>
     */
    public function resolve(string $host): array;
}
