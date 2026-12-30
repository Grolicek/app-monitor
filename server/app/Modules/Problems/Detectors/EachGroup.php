<?php

declare(strict_types=1);

namespace App\Modules\Problems\Detectors;

use App\Core\Data\ProblemReport;
use App\Modules\Problems\Evaluation\EventGroup;
use Closure;
use Generator;

/**
 * Turns groups of events into reports. A group that cannot be read is logged and never stops the others.
 */
final class EachGroup
{
    /**
     * @param  list<EventGroup>  $groups
     * @param  Closure(EventGroup): ProblemReport  $make
     * @return Generator<int, ProblemReport>
     */
    public static function report(array $groups, Closure $make): Generator
    {
        foreach ($groups as $group) {
            $report = rescue(fn (): ProblemReport => $make($group));

            if ($report instanceof ProblemReport) {
                yield $report;
            }
        }
    }
}
