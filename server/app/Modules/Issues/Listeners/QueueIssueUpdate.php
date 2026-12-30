<?php

declare(strict_types=1);

namespace App\Modules\Issues\Listeners;

use App\Core\Events\ProblemOpened;
use App\Core\Events\ProblemReopened;
use App\Core\Events\ProblemRepeated;
use App\Core\Events\ProblemResolved;
use App\Core\Events\ProblemWorsened;
use App\Models\IssueConnection;
use App\Models\Problem;
use App\Models\ProblemIssue;
use App\Modules\Issues\IssueChange;
use App\Modules\Issues\IssueRules;
use App\Modules\Issues\Jobs\UpdateIssue;

/** Queues work only when it would change something, because problems repeat every minute. */
final readonly class QueueIssueUpdate
{
    public function __construct(private IssueRules $rules) {}

    public function handle(ProblemOpened|ProblemReopened|ProblemRepeated|ProblemResolved|ProblemWorsened $event): void
    {
        $problem = $event->problem;
        $change = match (true) {
            $event instanceof ProblemReopened => IssueChange::Reopened,
            $event instanceof ProblemResolved => IssueChange::Resolved,
            default => IssueChange::Seen,
        };

        if ($this->wouldChangeSomething($problem, $change)) {
            UpdateIssue::dispatch($problem->id, $change);
        }
    }

    private function wouldChangeSomething(Problem $problem, IssueChange $change): bool
    {
        if ($problem->environment->project->workspace->isDemo()) {
            return false;
        }

        $issue = ProblemIssue::query()->where('problem_id', $problem->id)->first();

        if ($issue !== null) {
            return $change !== IssueChange::Seen || $this->rules->deservesRepeatComment($problem, $issue);
        }

        if ($change === IssueChange::Resolved || ! $this->rules->deservesIssue($problem)) {
            return false;
        }

        return IssueConnection::query()
            ->where('project_id', $problem->environment->project_id)
            ->where('is_enabled', true)
            ->exists();
    }
}
