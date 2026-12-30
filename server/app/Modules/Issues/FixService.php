<?php

declare(strict_types=1);

namespace App\Modules\Issues;

use App\Core\Contracts\FixRunner;
use App\Core\Enums\ProblemActivityType;
use App\Core\ModuleRegistry;
use App\Models\IssueConnection;
use App\Models\Problem;
use App\Models\ProblemActivity;
use Illuminate\Contracts\Auth\Factory;
use Illuminate\Support\Facades\Cache;

final readonly class FixService
{
    private const int MINUTES_BETWEEN_REQUESTS = 10;

    public function __construct(private ModuleRegistry $modules, private Factory $auth) {}

    public function isAvailable(Problem $problem): bool
    {
        return $this->configuredConnection($problem) !== null;
    }

    /**
     * Start the job of the target project and return the address where it can be followed.
     *
     * @throws IssueException
     */
    public function propose(Problem $problem): string
    {
        $connection = $this->configuredConnection($problem);

        if ($connection === null) {
            throw new IssueException(__('This project has no job that proposes fixes.'));
        }

        if ($problem->environment->project->workspace->isDemo()) {
            throw new IssueException(__('The demo workspace sends nothing.'));
        }

        $requestKey = "issues:fix:{$problem->id}";

        if (! Cache::add($requestKey, true, now()->addMinutes(self::MINUTES_BETWEEN_REQUESTS))) {
            throw new IssueException(__('A fix was requested a moment ago. Try again in a few minutes.'));
        }

        try {
            $url = $this->modules->get(FixRunner::class, $connection->type)->propose($connection->config, $problem);
        } catch (IssueException $exception) {
            Cache::forget($requestKey);

            throw $exception;
        }

        ProblemActivity::query()->create([
            'problem_id' => $problem->id,
            'user_id' => $this->auth->guard()->id(),
            'type' => ProblemActivityType::FixRequested,
            'data' => ['url' => $url],
            'created_at' => now(),
        ]);

        return $url;
    }

    private function configuredConnection(Problem $problem): ?IssueConnection
    {
        if (! $problem->kind->isCodeProblem()) {
            return null;
        }

        $problem->loadMissing('environment.project.issueConnection');
        $connection = $problem->environment->project->issueConnection;
        $runner = $this->modules->all(FixRunner::class)[$connection?->type] ?? null;

        if ($connection === null || $runner === null || ! $connection->is_enabled) {
            return null;
        }

        return $runner::isConfigured($connection->config) ? $connection : null;
    }
}
