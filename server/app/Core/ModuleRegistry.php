<?php

declare(strict_types=1);

namespace App\Core;

use Illuminate\Contracts\Container\Container;
use InvalidArgumentException;

final class ModuleRegistry
{
    /** @var array<class-string, array<string, class-string>> */
    private array $modules = [];

    public function __construct(private readonly Container $container) {}

    /**
     * @param  class-string  $contract
     * @param  class-string  $implementation
     */
    public function register(string $contract, string $implementation): void
    {
        if (! is_subclass_of($implementation, $contract)) {
            throw new InvalidArgumentException("{$implementation} does not implement {$contract}");
        }

        $this->modules[$contract][$implementation::key()] = $implementation;
    }

    /**
     * @param  class-string  $contract
     * @return array<string, class-string>
     */
    public function all(string $contract): array
    {
        return $this->modules[$contract] ?? [];
    }

    /**
     * @template T of object
     *
     * @param  class-string<T>  $contract
     * @return T
     */
    public function get(string $contract, string $key): object
    {
        $implementation = $this->modules[$contract][$key] ?? null;

        if ($implementation === null) {
            throw new InvalidArgumentException("No module {$key} is registered for {$contract}");
        }

        return $this->container->make($implementation);
    }
}
