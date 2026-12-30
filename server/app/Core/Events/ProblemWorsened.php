<?php

declare(strict_types=1);

namespace App\Core\Events;

use App\Models\Problem;

final readonly class ProblemWorsened
{
    public function __construct(public Problem $problem) {}
}
