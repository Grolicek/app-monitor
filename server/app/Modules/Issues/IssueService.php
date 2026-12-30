<?php

declare(strict_types=1);

namespace App\Modules\Issues;

use App\Core\Contracts\IssueTracker;
use App\Core\Data\IssueReference;
use App\Core\Enums\ProblemActivityType;
use App\Core\ModuleRegistry;
use App\Models\IssueConnection;
use App\Models\Problem;
use App\Models\ProblemActivity;
use App\Models\ProblemIssue;
use Closure;
use Illuminate\Contracts\Auth\Factory;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final readonly class IssueService
{
    private const int LOCK_SECONDS = 60;

    private const int LOCK_WAIT_SECONDS = 20;

    public function __construct(
        private ModuleRegistry $modules,
        private IssueWriter $writer,
        private Factory $auth,
    ) {}

    /**
     * Return the issue of the problem and create it first when there is none.
     *
     * @throws IssueException
     */
    public function create(Problem $problem): ProblemIssue
    {
        return $this->whileLocked($problem, function () use ($problem): ProblemIssue {
            $existing = ProblemIssue::query()->where('problem_id', $problem->id)->first();

            if ($existing !== null) {
                return $existing;
            }

            $problem->loadMissing('environment.project.workspace');

            if ($problem->environment->project->workspace->isDemo()) {
                throw new IssueException(__('The demo workspace sends nothing.'));
            }

            $connection = $this->connectionOf($problem);

            try {
                $reference = $this->tracker($connection)->create(
                    $connection->config,
                    $this->writer->title($problem),
                    $this->writer->body($problem),
                );
            } catch (IssueException $exception) {
                $this->recordFailure($problem, $connection, $exception);

                throw $exception;
            }

            $issue = $this->link($problem, $connection, $reference);
            $this->recordActivity($problem, $issue === null ? ProblemActivityType::IssueUnlinked : ProblemActivityType::IssueCreated, [
                'externalId' => $reference->externalId,
                'url' => $reference->url,
            ]);

            if ($issue === null) {
                throw new IssueException(__('The issue connection changed while the issue was created. Its link is in the history.'));
            }

            $this->clearError($connection);

            return $issue;
        });
    }

    public function tracker(IssueConnection $connection): IssueTracker
    {
        return $this->modules->get(IssueTracker::class, $connection->type);
    }

    public function clearError(IssueConnection $connection): void
    {
        if ($connection->last_error !== null) {
            $connection->update(['last_error' => null]);
        }
    }

    /**
     * Return null when the connection leads to another place by now, where the number belongs to a different issue.
     */
    private function link(Problem $problem, IssueConnection $connection, IssueReference $reference): ?ProblemIssue
    {
        return DB::transaction(function () use ($problem, $connection, $reference): ?ProblemIssue {
            $current = IssueConnection::query()->lockForUpdate()->find($connection->id);

            if ($current?->type !== $connection->type || $current->config != $connection->config) {
                return null;
            }

            return ProblemIssue::query()->create([
                'problem_id' => $problem->id,
                'issue_connection_id' => $connection->id,
                'external_id' => $reference->externalId,
                'url' => $reference->url,
                'is_open' => $reference->isOpen,
                'reported_occurrences' => $problem->occurrences,
                'synced_at' => now(),
            ]);
        });
    }

    private function connectionOf(Problem $problem): IssueConnection
    {
        $problem->loadMissing('environment');
        $connection = IssueConnection::query()
            ->where('project_id', $problem->environment->project_id)
            ->where('is_enabled', true)
            ->first();

        return $connection ?? throw new IssueException(__('This project has no active issue connection.'));
    }

    private function recordFailure(Problem $problem, IssueConnection $connection, IssueException $exception): void
    {
        $connection->update(['last_error' => $exception->getMessage()]);
        $this->recordActivity($problem, ProblemActivityType::IssueFailed, ['reason' => $exception->getMessage()]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function recordActivity(Problem $problem, ProblemActivityType $type, array $data): void
    {
        ProblemActivity::query()->create([
            'problem_id' => $problem->id,
            'user_id' => $this->auth->guard()->id(),
            'type' => $type,
            'data' => $data,
            'created_at' => now(),
        ]);
    }

    /**
     * @param  Closure(): ProblemIssue  $callback
     */
    private function whileLocked(Problem $problem, Closure $callback): ProblemIssue
    {
        try {
            return Cache::lock("issues:problem:{$problem->id}", self::LOCK_SECONDS)->block(self::LOCK_WAIT_SECONDS, $callback);
        } catch (LockTimeoutException) {
            throw new IssueException(__('An issue is being created for this problem. Try again in a moment.'));
        }
    }
}
