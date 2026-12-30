<?php

declare(strict_types=1);

namespace App\Core\Contracts;

use Closure;

/**
 * Optional companion of a SystemSection whose fields and configuration do not match one to one.
 */
interface ConvertsSettings
{
    /**
     * Configuration that takes precedence over the plain paths, keyed by its path.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    public static function toConfig(array $values): array;

    /**
     * The fields that need a conversion, read from the configuration of the server.
     *
     * @param  Closure(string): mixed  $server  Reads one configuration path.
     * @return array<string, mixed>
     */
    public static function fromConfig(Closure $server): array;
}
