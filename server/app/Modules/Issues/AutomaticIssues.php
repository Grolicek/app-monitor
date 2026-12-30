<?php

declare(strict_types=1);

namespace App\Modules\Issues;

use App\Core\Events\IssueFloodStarted;
use App\Models\IssueConnection;
use App\Models\Problem;
use App\Models\ProblemIssue;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\Cache;

final readonly class AutomaticIssues
{
    private const int LOCK_SECONDS = 90;

    private const int LOCK_WAIT_SECONDS = 30;

    public function __construct(
        private IssueService $issues,
        private IssueRules $rules,
        private IssueWriter $writer,
        private Dispatcher $events,
    ) {}

    /**
     * @throws IssueException
     */
    public function apply(Problem $problem, IssueChange $change): void
    {
        $problem->loadMissing('environment.project.issueConnection');
        $project = $problem->environment->project;

        if ($project->observe_only || ! $project->issueConnection?->is_enabled) {
            return;
        }

        $issue = ProblemIssue::query()->where('problem_id', $problem->id)->first();

        if ($issue === null) {
            $this->createWithinLimit($problem);

            return;
        }

        $issue->setRelation('connection', $project->issueConnection);

        match ($change) {
            IssueChange::Seen => $this->countRepeats($problem, $issue),
            IssueChange::Reopened => $this->reopen($problem, $issue),
            IssueChange::Resolved => $this->announceResolution($problem, $issue),
        };
    }

    private function createWithinLimit(Problem $problem): void
    {
        if (! $this->rules->deservesIssue($problem)) {
            return;
        }

        $project = $problem->environment->project;

        Cache::lock("issues:project:{$project->id}", self::LOCK_SECONDS)->block(self::LOCK_WAIT_SECONDS, function () use ($problem, $project): void {
            $maximumPerHour = (int) config('monitor.issues.maximum_per_project_per_hour');

            if ($this->createdInLastHour($project->issueConnection) < $maximumPerHour) {
                $this->issues->create($problem);

                return;
            }

            if (Cache::add("issues:flood:{$project->id}", true, now()->addHour())) {
                $this->events->dispatch(new IssueFloodStarted($project, $maximumPerHour));
            }
        });
    }

    private function createdInLastHour(IssueConnection $connection): int
    {
        return ProblemIssue::query()
            ->where('issue_connection_id', $connection->id)
            ->where('created_at', '>', now()->subHour())
            ->count();
    }

    private function countRepeats(Problem $problem, ProblemIssue $issue): void
    {
        if ($this->rules->deservesRepeatComment($problem, $issue)) {
            $this->comment($problem, $issue, $this->writer->repeatedComment($problem, $issue));
        }
    }

    private function reopen(Problem $problem, ProblemIssue $issue): void
    {
        if (! $this->rules->isActive($problem)) {
            return;
        }

        $tracker = $this->issues->tracker($issue->connection);
        $current = $tracker->find($issue->connection->config, $issue->external_id);

        if ($current === null) {
            $issue->delete();
            $this->createWithinLimit($problem);

            return;
        }

        if (! $current->isOpen) {
            $tracker->reopen($issue->connection->config, $issue->external_id);
        }

        $issue->update(['url' => $current->url, 'is_open' => true, 'synced_at' => now()]);
        $this->comment($problem, $issue, $this->writer->reopenedComment($problem));
    }

    private function announceResolution(Problem $problem, ProblemIssue $issue): void
    {
        if ($issue->is_open && $problem->resolved_at !== null && ! $this->rules->isActive($problem)) {
            $this->comment($problem, $issue, $this->writer->resolvedComment($problem));
        }
    }

    private function comment(Problem $problem, ProblemIssue $issue, string $body): void
    {
        $this->issues->tracker($issue->connection)->comment($issue->connection->config, $issue->external_id, $body);
        $issue->update(['reported_occurrences' => $problem->occurrences, 'last_commented_at' => now()]);
        $this->issues->clearError($issue->connection);
    }
}
