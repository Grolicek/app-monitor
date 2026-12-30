<?php

declare(strict_types=1);

namespace Monitor\Laravel\Health\Checks;

use Illuminate\Database\DatabaseManager;
use Monitor\Laravel\Health\HealthCheck;
use Monitor\Laravel\Health\HealthResult;
use Throwable;

final readonly class DatabaseCheck implements HealthCheck
{
    public function __construct(private DatabaseManager $database) {}

    public function name(): string
    {
        return 'database:responseTime';
    }

    public function run(): HealthResult
    {
        $startedAt = hrtime(true);

        try {
            $this->database->connection()->selectOne('select 1');
        } catch (Throwable) {
            return HealthResult::fail('The database does not answer.');
        }

        return HealthResult::pass(round((hrtime(true) - $startedAt) / 1_000_000, 1), 'ms');
    }
}
