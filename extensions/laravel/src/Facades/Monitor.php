<?php

declare(strict_types=1);

namespace Monitor\Laravel\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @method static void event(string $name, array<string, mixed> $attributes = [])
 * @method static void heartbeat(string $service, int $everySeconds = 60)
 * @method static mixed measure(string $name, callable $callback)
 * @method static void beforeSend(callable $callback)
 * @method static void ignore(string ...$names)
 *
 * @see \Monitor\Laravel\Monitor
 */
final class Monitor extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return \Monitor\Laravel\Monitor::class;
    }
}
