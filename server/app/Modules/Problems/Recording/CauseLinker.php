<?php

declare(strict_types=1);

namespace App\Modules\Problems\Recording;

use App\Core\Enums\ProblemKind;
use App\Core\Enums\ProblemState;
use App\Core\Enums\Severity;
use App\Models\Environment;
use App\Models\Problem;
use App\Modules\Problems\Detectors\CauseFinder;
use App\Modules\Problems\Detectors\ExceptionDetector;
use App\Modules\Problems\Detectors\Explanation;
use Illuminate\Support\Facades\DB;

/**
 * Places a problem beneath the one that causes it, so a person hears about both once. The cause takes over what its
 * consequence already said and becomes as severe as the consequence.
 */
final readonly class CauseLinker
{
    private const int SAME_TROUBLE_MINUTES = 30;

    private const int DEADLOCK_ATTEMPTS = 3;

    public function __construct(
        private CauseFinder $causes,
        private DependencyLinker $dependencies,
        private ProblemTransitions $transitions,
    ) {}

    /**
     * The caller holds the row lock inside a transaction.
     */
    public function explain(Problem $problem, ?string $explainedBy): void
    {
        if ($explainedBy === null && $problem->explained_by === null) {
            return;
        }

        $problem->explained_by = $explainedBy;
        $this->dependencies->link($problem);

        if ($explainedBy !== null && $problem->parent_id !== null) {
            $this->speakThrough(Problem::query()->lockForUpdate()->findOrFail($problem->parent_id), $problem);
        }
    }

    /**
     * The final failure of a job arrives after its exceptions, so recent exceptions are compared with it again.
     */
    public function explainRecentExceptions(Environment $environment): void
    {
        $prefix = ExceptionDetector::key().':';
        $problems = Problem::query()
            ->where('environment_id', $environment->id)
            ->where('kind', ProblemKind::Exception)
            ->whereNot('state', ProblemState::Resolved)
            ->where('last_seen_at', '>', now()->subMinutes(CauseFinder::WINDOW_MINUTES))
            ->pluck('fingerprint', 'id');
        $hashes = $problems->map(fn (string $fingerprint): string => substr($fingerprint, strlen($prefix)));

        foreach ($this->causes->behindExceptions($environment, array_values($hashes->all())) as $hash => $explanation) {
            rescue(fn () => $this->explainAgain((int) $hashes->search($hash), $explanation));
        }
    }

    private function explainAgain(int $id, Explanation $explanation): void
    {
        DB::transaction(function () use ($id, $explanation): void {
            $problem = Problem::query()->lockForUpdate()->find($id);

            if ($problem !== null && $problem->state !== ProblemState::Resolved) {
                $this->explain($problem, $explanation->fingerprint);
            }
        }, self::DEADLOCK_ATTEMPTS);
    }

    private function speakThrough(Problem $cause, Problem $consequence): void
    {
        $wasAnnounced = $consequence->alerted_at?->isAfter(now()->subMinutes(self::SAME_TROUBLE_MINUTES)) ?? false;

        if ($wasAnnounced && $cause->alerted_at === null) {
            $cause->update([
                'alerted_at' => $consequence->alerted_at,
                'escalated_at' => $consequence->escalated_at,
                'last_notified_at' => $consequence->last_notified_at,
            ]);
        }

        if ($consequence->severity === Severity::Critical && $cause->severity !== Severity::Critical) {
            $this->transitions->worsen($cause, Severity::Critical);
        }
    }
}
