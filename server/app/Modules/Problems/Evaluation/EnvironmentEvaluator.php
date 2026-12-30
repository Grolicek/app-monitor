<?php

declare(strict_types=1);

namespace App\Modules\Problems\Evaluation;

use App\Core\Contracts\Detector;
use App\Core\Contracts\ProblemRecorder;
use App\Core\Data\ProblemReport;
use App\Core\Enums\ProblemKind;
use App\Core\Enums\ProblemState;
use App\Core\ModuleRegistry;
use App\Models\Environment;
use App\Models\Problem;
use App\Modules\Problems\Notifications\NotificationPlanner;
use App\Modules\Problems\Recording\CauseLinker;
use App\Modules\Problems\Recording\ProblemTransitions;
use Closure;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\DeadlockException;
use Illuminate\Support\Facades\DB;
use LogicException;
use Throwable;

final readonly class EnvironmentEvaluator
{
    private const int INTERRUPTED_AFTER_MINUTES = 5;

    private const int DEADLOCK_ATTEMPTS = 3;

    public function __construct(
        private Application $app,
        private ModuleRegistry $modules,
        private ProblemRecorder $recorder,
        private ProblemTransitions $transitions,
        private CauseLinker $causes,
        private NotificationPlanner $notifications,
    ) {}

    public function evaluate(Environment $environment): void
    {
        $previousLocale = $this->app->getLocale();
        $this->app->setLocale($environment->project->workspace->locale);

        try {
            $this->noticeInterruption($environment);

            foreach ($this->modules->all(Detector::class) as $key => $class) {
                rescue(fn () => $this->runDetector($environment, $key, $this->app->make($class)));
            }

            rescue(fn () => $this->causes->explainRecentExceptions($environment));
            rescue(fn () => $this->endMutes($environment));
            rescue(fn () => $this->resolveForgotten($environment));
            rescue(fn () => $this->notifications->plan($environment));
        } finally {
            $this->app->setLocale($previousLocale);
        }
    }

    /**
     * After a pause of the monitor itself nothing may count as missed that could have arrived during the pause.
     */
    private function noticeInterruption(Environment $environment): void
    {
        $state = EvaluationState::of($environment);
        $wasInterrupted = $state->evaluated_at?->isBefore(now()->subMinutes(self::INTERRUPTED_AFTER_MINUTES)) ?? false;

        $state->update([
            'evaluated_at' => now(),
            'resumed_at' => $wasInterrupted ? now() : $state->resumed_at,
        ]);
    }

    private function runDetector(Environment $environment, string $key, Detector $detector): void
    {
        DB::transaction(function () use ($environment, $key, $detector): void {
            $present = [];

            foreach ($detector->detect($environment) as $report) {
                if (! str_starts_with($report->fingerprint, "{$key}:")) {
                    throw new LogicException("A fingerprint of the detector {$key} must start with its key.");
                }

                $present[$report->fingerprint] = true;
                $this->record($environment, $report);
            }

            $this->clearAbsent($environment, $key, $detector, $present);
        }, self::DEADLOCK_ATTEMPTS);
    }

    /**
     * A report that cannot be stored costs only itself. After a deadlock the whole detector runs again.
     */
    private function record(Environment $environment, ProblemReport $report): void
    {
        try {
            $this->recorder->record($environment, $report);
        } catch (DeadlockException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /**
     * @param  array<string, true>  $present
     */
    private function clearAbsent(Environment $environment, string $key, Detector $detector, array $present): void
    {
        $unresolved = Problem::query()
            ->with('service')
            ->where('environment_id', $environment->id)
            ->whereNot('state', ProblemState::Resolved)
            ->whereNotIn('kind', $this->codeKinds())
            ->whereRaw('starts_with(fingerprint, ?)', ["{$key}:"])
            ->orderBy('id')
            ->get();

        foreach ($unresolved as $problem) {
            $isKept = isset($present[$problem->fingerprint])
                || ($detector instanceof KeepsProblems && $detector->keeps($environment, $problem));

            if (! $isKept) {
                $this->recorder->clear($environment, $problem->fingerprint);
            }
        }
    }

    private function endMutes(Environment $environment): void
    {
        $ids = Problem::query()
            ->where('environment_id', $environment->id)
            ->where('state', ProblemState::Muted)
            ->where('muted_until', '<=', now())
            ->pluck('id');

        foreach ($ids as $id) {
            $this->change($id, $this->transitions->unmuteWhenOver(...));
        }
    }

    private function resolveForgotten(Environment $environment): void
    {
        $threshold = now()->subDays((int) config('monitor.problems.code_resolve_days'));

        $ids = Problem::query()
            ->where('environment_id', $environment->id)
            ->whereNot('state', ProblemState::Resolved)
            ->whereIn('kind', $this->codeKinds())
            ->where('last_seen_at', '<=', $threshold)
            ->where('opened_at', '<=', $threshold)
            ->pluck('id');

        foreach ($ids as $id) {
            $this->change($id, function (Problem $problem) use ($threshold): void {
                $isForgotten = $problem->state !== ProblemState::Resolved && $problem->last_seen_at->lessThanOrEqualTo($threshold);

                if ($isForgotten) {
                    $this->transitions->resolve($problem, because: 'not_seen');
                }
            });
        }
    }

    /**
     * @param  Closure(Problem): void  $change
     */
    private function change(int $id, Closure $change): void
    {
        DB::transaction(function () use ($id, $change): void {
            $problem = Problem::query()->lockForUpdate()->find($id);

            if ($problem !== null) {
                $change($problem);
            }
        });
    }

    /**
     * @return list<ProblemKind>
     */
    private function codeKinds(): array
    {
        return array_values(array_filter(ProblemKind::cases(), fn (ProblemKind $kind): bool => $kind->isCodeProblem()));
    }
}
