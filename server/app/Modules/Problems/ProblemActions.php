<?php

declare(strict_types=1);

namespace App\Modules\Problems;

use App\Core\Enums\ProblemActivityType;
use App\Core\Enums\ProblemState;
use App\Core\Events\ProblemAcknowledged;
use App\Models\Problem;
use App\Models\User;
use App\Modules\Problems\Recording\ProblemTransitions;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Everything a person can do with a problem. An action that does not fit the current state changes nothing.
 */
final readonly class ProblemActions
{
    private const int TRANSACTION_ATTEMPTS = 3;

    public function __construct(private ProblemTransitions $transitions) {}

    public function acknowledge(Problem $problem, User $user): Problem
    {
        return $this->change($problem, function (Problem $problem) use ($user): void {
            if (! in_array($problem->state, [ProblemState::Open, ProblemState::Muted], true)) {
                return;
            }

            $problem->update([
                'state' => ProblemState::Acknowledged,
                'acknowledged_at' => now(),
                'muted_until' => null,
            ]);
            $this->transitions->note($problem, ProblemActivityType::Acknowledged, $user);
            $this->transitions->fireAfterCommit(new ProblemAcknowledged($problem));
        });
    }

    /**
     * Without minutes the problem stays muted until somebody unmutes it.
     */
    public function mute(Problem $problem, User $user, ?int $minutes = null): Problem
    {
        return $this->change($problem, function (Problem $problem) use ($user, $minutes): void {
            if ($problem->state === ProblemState::Resolved) {
                return;
            }

            $mutedUntil = $minutes === null ? null : now()->addMinutes(max(1, $minutes));

            $problem->update(['state' => ProblemState::Muted, 'muted_until' => $mutedUntil]);
            $this->transitions->note($problem, ProblemActivityType::Muted, $user, [
                'minutes' => $minutes,
                'until' => $mutedUntil?->toIso8601String(),
            ]);
        });
    }

    public function unmute(Problem $problem, User $user): Problem
    {
        return $this->change($problem, function (Problem $problem) use ($user): void {
            if ($problem->state === ProblemState::Muted) {
                $this->transitions->unmute($problem, $user);
            }
        });
    }

    public function resolve(Problem $problem, User $user): Problem
    {
        return $this->change($problem, function (Problem $problem) use ($user): void {
            if ($problem->state !== ProblemState::Resolved) {
                $this->transitions->resolve($problem, $user, 'person');
            }
        });
    }

    public function reopen(Problem $problem, User $user): Problem
    {
        return $this->change($problem, function (Problem $problem) use ($user): void {
            if ($problem->state === ProblemState::Resolved) {
                $this->transitions->reopen($problem, $user);
            }
        });
    }

    public function assign(Problem $problem, User $user, ?User $owner): Problem
    {
        return $this->change($problem, function (Problem $problem) use ($user, $owner): void {
            if ($problem->owner_id === $owner?->id) {
                return;
            }

            $problem->update(['owner_id' => $owner?->id]);
            $this->transitions->note($problem, ProblemActivityType::Assigned, $user, [
                'ownerId' => $owner?->id,
                'ownerName' => $owner?->name,
            ]);
        });
    }

    public function comment(Problem $problem, User $user, string $text): Problem
    {
        return $this->change($problem, function (Problem $problem) use ($user, $text): void {
            $this->transitions->note($problem, ProblemActivityType::Commented, $user, ['text' => $text]);
        });
    }

    /**
     * @param  Closure(Problem): void  $change
     */
    private function change(Problem $problem, Closure $change): Problem
    {
        return DB::transaction(function () use ($problem, $change): Problem {
            $locked = Problem::query()->lockForUpdate()->findOrFail($problem->id);

            $this->transitions->unmuteWhenOver($locked);
            $change($locked);

            return $locked;
        }, self::TRANSACTION_ATTEMPTS);
    }
}
