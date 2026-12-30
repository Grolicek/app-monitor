<?php

declare(strict_types=1);

namespace App\Modules\Problems\Evaluation;

use App\Models\Environment;
use App\Models\Problem;

/**
 * Optional companion of a detector. A problem it no longer reports stays open while its end is not proven.
 */
interface KeepsProblems
{
    public function keeps(Environment $environment, Problem $problem): bool;
}
