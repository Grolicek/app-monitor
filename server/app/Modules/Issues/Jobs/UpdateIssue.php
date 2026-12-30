<?php

declare(strict_types=1);

namespace App\Modules\Issues\Jobs;

use App\Models\IssueConnection;
use App\Models\Problem;
use App\Modules\Issues\AutomaticIssues;
use App\Modules\Issues\IssueChange;
use App\Modules\Issues\IssueException;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Traits\Localizable;

final class UpdateIssue implements ShouldBeUnique, ShouldQueue
{
    use Localizable;
    use Queueable;

    public int $tries = 3;

    public int $timeout = 80;

    public int $uniqueFor = 7200;

    public function __construct(public readonly int $problemId, public readonly IssueChange $change)
    {
        $this->afterCommit();
    }

    public function uniqueId(): string
    {
        return "{$this->problemId}:{$this->change->value}";
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [300, 3600];
    }

    public function handle(AutomaticIssues $issues): void
    {
        $problem = Problem::query()->with(['environment.project.issueConnection', 'environment.project.workspace'])->find($this->problemId);

        if ($problem?->environment === null) {
            return;
        }

        try {
            $this->withLocale(
                $problem->environment->project->workspace->locale,
                fn () => $issues->apply($problem, $this->change),
            );
        } catch (IssueException $exception) {
            IssueConnection::query()
                ->where('project_id', $problem->environment->project_id)
                ->update(['last_error' => $exception->getMessage()]);

            throw $exception;
        }
    }
}
