<?php

declare(strict_types=1);

namespace Monitor\Laravel\Health;

interface HealthCheck
{
    /**
     * The name of the check in the report, such as `payments:gateway`.
     */
    public function name(): string;

    /**
     * Look at one thing and answer quickly. An exception counts as a failure and its text stays private.
     */
    public function run(): HealthResult;
}
