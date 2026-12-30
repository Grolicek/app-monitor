<?php

declare(strict_types=1);

namespace App\Core\Contracts;

use App\Core\Data\ProblemReport;
use App\Models\Environment;
use App\Models\Problem;

interface ProblemRecorder
{
    /**
     * Open, update, worsen or reopen the problem of the fingerprint.
     */
    public function record(Environment $environment, ProblemReport $report): Problem;

    /**
     * Resolve the problem of the fingerprint when one is unresolved.
     */
    public function clear(Environment $environment, string $fingerprint): ?Problem;
}
