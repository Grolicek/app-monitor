<?php

declare(strict_types=1);

namespace App\Modules\Issues\Jobs;

use App\Core\Enums\ProblemState;
use App\Models\IssueConnection;
use App\Models\ProblemIssue;
use App\Modules\Issues\IssueException;
use App\Modules\Issues\IssueService;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Traits\Localizable;

final class SyncIssues implements ShouldBeUnique, ShouldQueue
{
    use Localizable;
    use Queueable;

    private const int ISSUES_PER_RUN = 100;

    private const int SECONDS_PER_RUN = 50;

    public int $tries = 1;

    public int $timeout = 80;

    public int $uniqueFor = 900;

    public function __construct(public readonly int $connectionId) {}

    public function uniqueId(): string
    {
        return (string) $this->connectionId;
    }

    public function handle(IssueService $issues): void
    {
        $connection = IssueConnection::query()
            ->with('project.workspace')
            ->whereHas('project')
            ->where('is_enabled', true)
            ->find($this->connectionId);

        if ($connection !== null) {
            $this->withLocale($connection->project->workspace->locale, fn () => $this->sync($connection, $issues));
        }
    }

    private function sync(IssueConnection $connection, IssueService $issues): void
    {
        $tracker = $issues->tracker($connection);
        $deadline = now()->addSeconds(self::SECONDS_PER_RUN);

        try {
            foreach ($this->leastRecentlySynced($connection) as $issue) {
                if ($deadline->isPast()) {
                    return;
                }

                $reference = $tracker->find($connection->config, $issue->external_id);
                $issue->update(['is_open' => $reference !== null && $reference->isOpen, 'synced_at' => now()]);
            }
        } catch (IssueException $exception) {
            $connection->update(['last_error' => $exception->getMessage()]);

            return;
        }

        $issues->clearError($connection);
    }

    /**
     * @return iterable<ProblemIssue>
     */
    private function leastRecentlySynced(IssueConnection $connection): iterable
    {
        return ProblemIssue::query()
            ->where('issue_connection_id', $connection->id)
            ->where(function (Builder $query): void {
                $query->where('is_open', true)
                    ->orWhereHas('problem', fn (Builder $problem) => $problem->where('state', '!=', ProblemState::Resolved));
            })
            ->orderByRaw('synced_at asc nulls first')
            ->limit(self::ISSUES_PER_RUN)
            ->get();
    }
}
