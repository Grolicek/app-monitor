<?php

declare(strict_types=1);

namespace App\Modules\Problems\Notifications;

use App\Core\Enums\DeliveryStatus;
use App\Core\Enums\NotificationReason;
use App\Core\Enums\ProblemActivityType;
use App\Core\Enums\ProblemState;
use App\Core\Enums\Severity;
use App\Models\Channel;
use App\Models\Environment;
use App\Models\NotificationDelivery;
use App\Models\Problem;
use App\Modules\Problems\Recording\ProblemTransitions;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Decides from the stored state what has to be sent now. Whatever has to wait for the end of a quiet period, of a mute
 * or of the outage of a dependency is found again at the next run.
 */
final readonly class NotificationPlanner
{
    private const int FADING_MINUTES = 60;

    public function __construct(
        private ChannelSelector $channels,
        private DeliveryPlanner $deliveries,
        private ProblemTransitions $transitions,
        private QuietPeriods $quiet,
    ) {}

    public function plan(Environment $environment): void
    {
        $problems = Problem::query()
            ->with('service')
            ->where('environment_id', $environment->id)
            ->where('severity', Severity::Critical)
            ->where(function ($query): void {
                $query
                    ->where(fn ($open) => $open->where('state', ProblemState::Open)->whereNull('parent_id'))
                    ->orWhere(fn ($ended) => $ended->where('state', ProblemState::Resolved)->whereNotNull('alerted_at'));
            })
            ->orderBy('id')
            ->lazyById(200);

        foreach ($problems as $problem) {
            $problem->setRelation('environment', $environment);
            rescue(fn () => $this->planProblem($problem));
        }
    }

    public function planRecovery(Problem $problem): void
    {
        $hasNothingToEnd = $problem->alerted_at === null || $problem->state !== ProblemState::Resolved;

        if ($hasNothingToEnd || $problem->environment->project->workspace->isDemo()) {
            return;
        }

        $this->claim($problem, ProblemState::Resolved, 'alerted_at', $problem->alerted_at, ['alerted_at' => null], function () use ($problem): void {
            $sentTo = NotificationDelivery::query()
                ->where('problem_id', $problem->id)
                ->where('episode', $problem->episode)
                ->whereIn('status', [DeliveryStatus::Pending, DeliveryStatus::Sending, DeliveryStatus::Delivered])
                ->distinct()
                ->pluck('channel_id');

            if ($sentTo->isEmpty() && $problem->environment->project->observe_only) {
                $this->observe($problem, NotificationReason::Resolved);
            }

            foreach (Channel::query()->whereIn('id', $sentTo)->where('is_enabled', true)->get() as $channel) {
                $this->deliveries->forProblem($channel, $problem, NotificationReason::Resolved);
            }
        });
    }

    private function planProblem(Problem $problem): void
    {
        if ($problem->state === ProblemState::Resolved) {
            $this->planRecovery($problem);

            return;
        }

        if (! $problem->environment->is_production || $this->quiet->covers($problem)) {
            return;
        }

        if ($problem->alerted_at === null) {
            $this->planOpening($problem);

            return;
        }

        $this->planEscalation($problem);
        $this->planReminder($problem);
    }

    private function planOpening(Problem $problem): void
    {
        $isHeld = $problem->notify_after?->isFuture() ?? false;

        if ($isHeld || $this->isCauseJustResolved($problem)) {
            return;
        }

        $channels = $this->ordinaryChannels($problem);

        if ($channels->isEmpty() && ! $problem->environment->project->observe_only) {
            return;
        }

        $change = ['alerted_at' => now(), 'last_notified_at' => now()];

        $this->claim($problem, ProblemState::Open, 'alerted_at', null, $change, function () use ($problem, $channels): void {
            $this->announce($problem, $this->openingReason($problem), $channels);
        });
    }

    /**
     * What follows from a cause that somebody just resolved fades away without a word. New failures reopen the cause.
     */
    private function isCauseJustResolved(Problem $problem): bool
    {
        return $problem->explained_by !== null && Problem::query()
            ->where('environment_id', $problem->environment_id)
            ->where('fingerprint', $problem->explained_by)
            ->where('state', ProblemState::Resolved)
            ->where('resolved_at', '>', now()->subMinutes(self::FADING_MINUTES))
            ->exists();
    }

    private function planEscalation(Problem $problem): void
    {
        $isDue = $problem->alerted_at->isBefore(now()->subMinutes((int) config('monitor.notifications.escalate_after_minutes'))->addSecond());

        if (! $isDue || $problem->escalated_at !== null) {
            return;
        }

        $project = $problem->environment->project;
        $channels = $this->channels->escalation($project->workspace, $project->id, $problem->severity);

        if ($channels->isEmpty()) {
            return;
        }

        $this->claim($problem, ProblemState::Open, 'escalated_at', null, ['escalated_at' => now()], function () use ($problem, $channels): void {
            $this->announce($problem, NotificationReason::Escalated, $channels);
        });
    }

    private function planReminder(Problem $problem): void
    {
        $last = $problem->last_notified_at ?? $problem->alerted_at;
        $isDue = $last->isBefore(now()->subHours((int) config('monitor.notifications.reminder_hours'))->addSecond());

        if (! $isDue) {
            return;
        }

        $this->claim($problem, ProblemState::Open, 'last_notified_at', $problem->last_notified_at, ['last_notified_at' => now()], function () use ($problem): void {
            $this->announce($problem, NotificationReason::Reminder, $this->ordinaryChannels($problem), ':'.now()->format('YmdHi'));
        });
    }

    /**
     * @param  Collection<int, Channel>  $channels
     */
    private function announce(Problem $problem, NotificationReason $reason, Collection $channels, string $suffix = ''): void
    {
        if ($problem->environment->project->observe_only) {
            $this->observe($problem, $reason, $channels);

            return;
        }

        foreach ($channels as $channel) {
            $this->deliveries->forProblem($channel, $problem, $reason, $suffix);
        }
    }

    /**
     * @param  Collection<int, Channel>|null  $channels
     */
    private function observe(Problem $problem, NotificationReason $reason, ?Collection $channels = null): void
    {
        $this->transitions->note($problem, ProblemActivityType::Notified, null, [
            'reason' => $reason->value,
            'observed' => true,
            'channels' => $channels?->pluck('name')->all() ?? [],
        ]);
    }

    private function openingReason(Problem $problem): NotificationReason
    {
        $latest = $problem->activities()
            ->whereIn('type', [ProblemActivityType::Opened, ProblemActivityType::Worsened, ProblemActivityType::Reopened])
            ->latest('id')
            ->first();

        return match ($latest?->type) {
            ProblemActivityType::Worsened => NotificationReason::Worsened,
            ProblemActivityType::Reopened => NotificationReason::Reopened,
            default => NotificationReason::Opened,
        };
    }

    /**
     * @return Collection<int, Channel>
     */
    private function ordinaryChannels(Problem $problem): Collection
    {
        $project = $problem->environment->project;

        return $this->channels->ordinary($project->workspace, $project->id, $problem->severity);
    }

    /**
     * Change the row only when nobody changed it since it was read, then plan inside the same transaction.
     *
     * @param  array<string, mixed>  $change
     * @param  Closure(): void  $plan
     */
    private function claim(Problem $problem, ProblemState $state, string $column, mixed $expected, array $change, Closure $plan): void
    {
        DB::transaction(function () use ($problem, $state, $column, $expected, $change, $plan): void {
            $claimed = Problem::query()
                ->whereKey($problem->id)
                ->where('episode', $problem->episode)
                ->where('state', $state)
                ->when($expected === null, fn ($query) => $query->whereNull($column))
                ->when($expected !== null, fn ($query) => $query->where($column, $expected))
                ->update($change);

            if ($claimed === 1) {
                $problem->fill($change)->syncOriginal();
                $plan();
            }
        });
    }
}
