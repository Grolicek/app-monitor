<?php

declare(strict_types=1);

namespace App\Core\Contracts;

use App\Core\Data\ProblemReport;
use App\Models\Environment;

interface Detector
{
    public static function key(): string;

    /**
     * Report every problem that is present at this moment.
     *
     * @return iterable<ProblemReport>
     */
    public function detect(Environment $environment): iterable;
}
