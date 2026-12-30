<?php

declare(strict_types=1);

namespace Monitor\Laravel\Tests\Fixtures;

use Monitor\Laravel\Health\HealthCheck;
use Monitor\Laravel\Health\HealthResult;
use RuntimeException;

final class BrokenCheck implements HealthCheck
{
    public static int $runs = 0;

    public function name(): string
    {
        return 'payments:gateway';
    }

    public function run(): HealthResult
    {
        self::$runs++;

        throw new RuntimeException('password=hunter2');
    }
}
