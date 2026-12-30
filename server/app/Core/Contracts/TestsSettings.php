<?php

declare(strict_types=1);

namespace App\Core\Contracts;

use App\Core\Data\TestOutcome;

/**
 * Optional companion of a SystemSection that can prove its values. They are in the configuration while the test runs.
 */
interface TestsSettings
{
    /**
     * @param  array<string, mixed>  $input
     */
    public function test(array $input): TestOutcome;
}
