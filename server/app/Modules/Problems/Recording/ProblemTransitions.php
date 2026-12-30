<?php

declare(strict_types=1);

namespace App\Modules\Problems\Recording;

use App\Core\Enums\ProblemActivityType;
use App\Core\Enums\ProblemKind;
use App\Core\Enums\ProblemState;
use App\Core\Enums\Severity;
use App\Core\Events\ProblemReopened;
use App\Core\Events\ProblemResolved;
use App\Core\Events\ProblemWorsened;
use App\Models\Problem;
use App\Models\User;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;

/**
 * State changes shared by the recorder and by people. The caller holds the row lock inside a transaction.
 */
final readonly class ProblemTransitions
{
    public function __construct(private DependencyLinker $dependencies, private Dispatcher $events) {}

    public function reopen(Problem $problem, ?User $user = null, bool $isRegression = false): void
    {
        $isStillMuted = $problem->stays_muted || ($problem->muted_until?->isFuture() ?? false);

        $problem->fill([
            'state' => $isStillMuted ? ProblemState::Muted : ProblemState::Open,
            'episode' => $problem->episode + 1,
            'regressions' => $problem->regressions + ($isRegression ? 1 : 0),
            'opened_at' => now(),
            'notify_after' => $this->flappingHold($problem),
            'acknowledged_at' => null,
            'muted_until' => $isStillMuted ? $problem->muted_until : null,
            'stays_muted' => false,
            'resolved_at' => null,
            'escalated_at' => null,
            'alerted_at' => null,
            'last_notified_at' => null,
        ])->save();

        $this->dependencies->link($problem);
        $this->note($problem, ProblemActivityType::Reopened, $user, [
            'regression' => $isRegression,
            'release' => $problem->release,
        ]);
        $this->fireAfterCommit(new ProblemReopened($problem));
    }

    public function worsen(Problem $problem, Severity $severity): void
    {
        $previous = $problem->severity;
        $problem->severity = $severity;
        $problem->acknowledged_at = null;

        if ($problem->state === ProblemState::Acknowledged) {
            $problem->state = ProblemState::Open;
        }

        $problem->save();
        $this->dependencies->link($problem);
        $this->note($problem, ProblemActivityType::Worsened, null, [
            'from' => $previous->value,
            'to' => $severity->value,
        ]);
        $this->fireAfterCommit(new ProblemWorsened($problem));
    }

    /**
     * The exceptions behind a failed job are the same trouble, so they end together with it.
     */
    public function resolve(Problem $problem, ?User $user = null, string $because = 'cleared'): void
    {
        $wasMuted = $problem->state === ProblemState::Muted;
        $isMuteKept = $wasMuted && $user === null;

        $problem->fill([
            'state' => ProblemState::Resolved,
            'resolved_at' => now(),
            'stays_muted' => $isMuteKept && $problem->muted_until === null,
            'muted_until' => $isMuteKept ? $problem->muted_until : null,
            'alerted_at' => $wasMuted ? null : $problem->alerted_at,
        ])->save();

        $this->note($problem, ProblemActivityType::Resolved, $user, ['cause' => $because]);

        foreach ($this->unresolvedCauses($problem) as $cause) {
            $this->resolve($cause, $user, $because);
        }

        $this->dependencies->releaseChildren($problem);
        $this->fireAfterCommit(new ProblemResolved($problem));
    }

    public function unmute(Problem $problem, ?User $user = null): void
    {
        $problem->fill([
            'state' => $problem->acknowledged_at === null ? ProblemState::Open : ProblemState::Acknowledged,
            'muted_until' => null,
            'stays_muted' => false,
        ])->save();

        $this->note($problem, ProblemActivityType::Unmuted, $user);
    }

    public function unmuteWhenOver(Problem $problem): void
    {
        $isOver = $problem->state === ProblemState::Muted
            && $problem->muted_until !== null
            && ! $problem->muted_until->isFuture();

        if ($isOver) {
            $this->unmute($problem);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function note(Problem $problem, ProblemActivityType $type, ?User $user = null, array $data = []): void
    {
        $problem->activities()->create([
            'type' => $type,
            'user_id' => $user?->id,
            'data' => $data,
            'created_at' => now(),
        ]);
    }

    /**
     * A failing listener must not undo or stop the work of its caller.
     */
    public function fireAfterCommit(object $event): void
    {
        DB::afterCommit(function () use ($event): void {
            rescue(function () use ($event): void {
                $this->events->dispatch($event);
            });
        });
    }

    /**
     * @return iterable<Problem>
     */
    private function unresolvedCauses(Problem $problem): iterable
    {
        return $problem->children()
            ->where('explained_by', $problem->fingerprint)
            ->whereIn('kind', [ProblemKind::Exception, ProblemKind::FailedJob])
            ->whereNot('state', ProblemState::Resolved)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();
    }

    private function flappingHold(Problem $problem): ?\DateTimeInterface
    {
        $flappingMinutes = (int) config('monitor.problems.flapping_minutes');
        $isFlapping = ! $problem->kind->isCodeProblem()
            && ($problem->resolved_at?->isAfter(now()->subMinutes($flappingMinutes)) ?? false);

        return $isFlapping ? now()->addMinutes((int) config('monitor.problems.flapping_hold_minutes')) : null;
    }
}
