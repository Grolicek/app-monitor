<?php

declare(strict_types=1);

namespace App\Modules\Problems\Recording;

use App\Core\Contracts\ProblemRecorder;
use App\Core\Data\ProblemReport;
use App\Core\Enums\ProblemActivityType;
use App\Core\Enums\ProblemState;
use App\Core\Events\ProblemOpened;
use App\Core\Events\ProblemRepeated;
use App\Core\Events\ProblemWorsened;
use App\Models\Environment;
use App\Models\Problem;
use Illuminate\Support\Facades\DB;

final readonly class DatabaseProblemRecorder implements ProblemRecorder
{
    private const int MAXIMUM_TITLE_LENGTH = 500;

    private const int TRANSACTION_ATTEMPTS = 3;

    public function __construct(
        private ProblemTransitions $transitions,
        private DependencyLinker $dependencies,
    ) {}

    public function record(Environment $environment, ProblemReport $report): Problem
    {
        return DB::transaction(function () use ($environment, $report): Problem {
            $problem = $this->locked($environment, $report->fingerprint);

            if ($problem === null && $this->insert($environment, $report)) {
                return $this->opened($environment, $report);
            }

            $problem ??= $this->locked($environment, $report->fingerprint);

            return $this->updated($problem ?? throw new \RuntimeException('The problem disappeared while it was recorded.'), $report);
        }, self::TRANSACTION_ATTEMPTS);
    }

    public function clear(Environment $environment, string $fingerprint): ?Problem
    {
        return DB::transaction(function () use ($environment, $fingerprint): ?Problem {
            $problem = $this->locked($environment, $fingerprint);

            if ($problem === null || $problem->state === ProblemState::Resolved) {
                return null;
            }

            $this->transitions->resolve($problem);

            return $problem;
        }, self::TRANSACTION_ATTEMPTS);
    }

    private function locked(Environment $environment, string $fingerprint): ?Problem
    {
        return Problem::query()
            ->where('environment_id', $environment->id)
            ->where('fingerprint', $fingerprint)
            ->lockForUpdate()
            ->first();
    }

    private function insert(Environment $environment, ProblemReport $report): bool
    {
        $now = now();

        $inserted = Problem::query()->insertOrIgnore([
            'environment_id' => $environment->id,
            'service_id' => $report->serviceId,
            'kind' => $report->kind->value,
            'fingerprint' => $report->fingerprint,
            'title' => $this->title($report),
            'severity' => $report->severity->value,
            'state' => ProblemState::Open->value,
            'occurrences' => max(1, $report->occurrences),
            'first_seen_at' => $report->occurredAt,
            'last_seen_at' => $report->occurredAt,
            'opened_at' => $now,
            'release' => $report->release,
            'context' => json_encode((object) $report->context, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return $inserted === 1;
    }

    private function opened(Environment $environment, ProblemReport $report): Problem
    {
        $problem = $this->locked($environment, $report->fingerprint)
            ?? throw new \RuntimeException('The problem disappeared while it was recorded.');

        $this->dependencies->link($problem);
        $this->transitions->note($problem, ProblemActivityType::Opened, null, [
            'severity' => $report->severity->value,
            'release' => $report->release,
        ]);
        $this->transitions->fireAfterCommit(new ProblemOpened($problem));

        return $problem;
    }

    private function updated(Problem $problem, ProblemReport $report): Problem
    {
        $this->transitions->unmuteWhenOver($problem);

        $isResolved = $problem->state === ProblemState::Resolved;
        $isLateArrival = $isResolved
            && $problem->kind->isCodeProblem()
            && $report->occurredAt->isBefore($problem->resolved_at);

        if ($isLateArrival) {
            $problem->update(['occurrences' => $problem->occurrences + $report->occurrences]);

            return $problem;
        }

        $this->refreshFacts($problem, $report, $isResolved);

        if ($isResolved) {
            $problem->severity = $report->severity;
            $this->transitions->reopen($problem, isRegression: true);

            return $problem;
        }

        $isWorse = $report->severity !== $problem->severity && $report->severity->isAtLeast($problem->severity);

        if ($isWorse) {
            $this->worsen($problem, $report);
        } else {
            $problem->save();
        }

        if ($report->occurrences > 0) {
            $this->transitions->fireAfterCommit(new ProblemRepeated($problem));
        }

        return $problem;
    }

    private function refreshFacts(Problem $problem, ProblemReport $report, bool $isNewEpisode): void
    {
        $added = $isNewEpisode ? max(1, $report->occurrences) : $report->occurrences;

        $problem->occurrences += $added;
        $problem->first_seen_at = $problem->first_seen_at->min($report->occurredAt);
        $problem->last_seen_at = $problem->last_seen_at->max($report->occurredAt);
        $problem->context = $report->context;
        $problem->service_id = $report->serviceId ?? $problem->service_id;
        $problem->release = $report->release ?? $problem->release;

        if (! $problem->kind->isCodeProblem()) {
            $problem->title = $this->title($report);
        }
    }

    private function worsen(Problem $problem, ProblemReport $report): void
    {
        $previous = $problem->severity;

        $problem->severity = $report->severity;
        $problem->acknowledged_at = null;

        if ($problem->state === ProblemState::Acknowledged) {
            $problem->state = ProblemState::Open;
        }

        $problem->save();

        $this->dependencies->link($problem);
        $this->transitions->note($problem, ProblemActivityType::Worsened, null, [
            'from' => $previous->value,
            'to' => $report->severity->value,
        ]);
        $this->transitions->fireAfterCommit(new ProblemWorsened($problem));
    }

    private function title(ProblemReport $report): string
    {
        return mb_strimwidth($report->title, 0, self::MAXIMUM_TITLE_LENGTH, '…');
    }
}
