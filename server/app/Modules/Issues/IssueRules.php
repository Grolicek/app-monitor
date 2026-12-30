<?php

declare(strict_types=1);

namespace App\Modules\Issues;

use App\Core\Enums\ProblemState;
use App\Models\Problem;
use App\Models\ProblemIssue;

/** Decides what happens without a person. */
final class IssueRules
{
    private const int HOURS_BETWEEN_COMMENTS = 24;

    public function deservesIssue(Problem $problem): bool
    {
        $problem->loadMissing('environment.project');

        return $problem->kind->isCodeProblem()
            && $problem->environment->is_production
            && ! $problem->environment->project->observe_only
            && $problem->parent_id === null
            && $this->isActive($problem)
            && $problem->occurrences >= (int) config('monitor.issues.minimum_occurrences');
    }

    public function deservesRepeatComment(Problem $problem, ProblemIssue $issue): bool
    {
        $lastWrittenAt = $issue->last_commented_at ?? $issue->created_at;

        return $issue->is_open
            && $this->isActive($problem)
            && $problem->occurrences > $issue->reported_occurrences
            && $lastWrittenAt->addHours(self::HOURS_BETWEEN_COMMENTS)->isPast();
    }

    public function isActive(Problem $problem): bool
    {
        return in_array($problem->state, [ProblemState::Open, ProblemState::Acknowledged], true);
    }
}
