<?php

declare(strict_types=1);

namespace App\Modules\Problems\Notifications;

use App\Core\Enums\NotificationReason;
use App\Core\Enums\ProblemActivityType;
use App\Core\Enums\ProblemState;
use App\Models\Channel;
use App\Models\Membership;
use App\Models\Problem;
use App\Models\Workspace;
use App\Modules\Problems\Recording\ProblemTransitions;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * One summary each working morning for every ordinary channel and every member who wants mail, in the timezone of the workspace.
 */
final readonly class DigestPlanner
{
    private const int LATEST_START_HOURS = 4;

    private const int MAXIMUM_PROBLEMS = 1000;

    public function __construct(
        private ChannelSelector $channels,
        private MemberSelector $members,
        private DeliveryPlanner $deliveries,
        private MessageBuilder $messages,
        private ProblemTransitions $transitions,
        private Repository $cache,
    ) {}

    public function plan(): void
    {
        foreach (Workspace::query()->withoutDemo()->lazyById(100) as $workspace) {
            rescue(fn () => $this->planWorkspace($workspace));
        }
    }

    private function planWorkspace(Workspace $workspace): void
    {
        $localNow = CarbonImmutable::now($workspace->timezone);

        if (! $this->isDue($workspace, $localNow)) {
            return;
        }

        $date = $localNow->toDateString();
        $doneKey = "problems:digest:{$workspace->id}:{$date}";

        if ($this->cache->has($doneKey)) {
            return;
        }

        $problems = $this->openProblems($workspace);
        [$observed, $announced] = $problems->partition(
            fn (Problem $problem): bool => $problem->environment->project->observe_only,
        );

        DB::transaction(function () use ($workspace, $announced, $observed, $date, $localNow): void {
            $channels = $this->digestChannels($workspace);

            foreach ($channels as $channel) {
                $this->planChannel($channel, $workspace, $announced, $date, $localNow);
            }

            foreach ($this->members->of($workspace) as $member) {
                $this->planMember($member, $channels, $announced, $date, $localNow);
            }

            $this->observe($observed);
        });

        $this->cache->put($doneKey, true, now()->addDay());
    }

    private function isDue(Workspace $workspace, CarbonImmutable $localNow): bool
    {
        $time = (string) ($workspace->settings['digestTime'] ?? config('monitor.notifications.digest_time'));

        if ($localNow->isWeekend() || preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time) !== 1) {
            return false;
        }

        $start = $localNow->setTimeFromTimeString($time);

        return $localNow->greaterThanOrEqualTo($start) && $localNow->lessThan($start->addHours(self::LATEST_START_HOURS));
    }

    /**
     * @param  Collection<int, Problem>  $problems
     */
    private function planChannel(Channel $channel, Workspace $workspace, Collection $problems, string $date, CarbonImmutable $localNow): void
    {
        $covered = $problems->filter(fn (Problem $problem): bool => $this->channels->covers(
            $channel,
            $problem->environment->project_id,
            $problem->severity,
        ))->values();

        if ($covered->isEmpty()) {
            $this->deliveries->skip($channel, NotificationReason::Digest, "digest:{$date}");

            return;
        }

        $message = $this->messages->digest($workspace, $covered, $localNow->subWeekday());

        $this->deliveries->forMessage($channel, $message, "digest:{$date}");
    }

    /**
     * A mail channel replaces the own summary only when it reports every problem of it to the same address.
     *
     * @param  Collection<int, Channel>  $channels
     * @param  Collection<int, Problem>  $problems
     */
    private function planMember(Membership $member, Collection $channels, Collection $problems, string $date, CarbonImmutable $localNow): void
    {
        $covered = $problems->filter(fn (Problem $problem): bool => $this->members->covers(
            $member,
            $problem->environment->project_id,
            $problem->severity,
        ))->values();

        if ($covered->isEmpty()) {
            $this->deliveries->skip($member, NotificationReason::Digest, "digest:{$date}");

            return;
        }

        $complete = $channels->filter(fn (Channel $channel): bool => $covered->every(
            fn (Problem $problem): bool => $this->channels->covers($channel, $problem->environment->project_id, $problem->severity),
        ));

        $this->deliveries->forMember(
            $member,
            NotificationReason::Digest,
            PersonalMessages::digestPlan($covered, $localNow->subWeekday()),
            "digest:{$date}",
            SharedAddresses::reach($complete, $member),
        );
    }

    /**
     * @param  Collection<int, Problem>  $problems
     */
    private function observe(Collection $problems): void
    {
        foreach ($problems->whereNull('last_notified_at') as $problem) {
            $problem->update(['last_notified_at' => now()]);
            $this->transitions->note($problem, ProblemActivityType::Notified, null, [
                'reason' => NotificationReason::Digest->value,
                'observed' => true,
            ]);
        }
    }

    /**
     * @return Collection<int, Problem>
     */
    private function openProblems(Workspace $workspace): Collection
    {
        return Problem::query()
            ->with('environment.project')
            ->whereHas('environment.project', fn ($query) => $query->where('workspace_id', $workspace->id))
            ->whereIn('state', [ProblemState::Open, ProblemState::Acknowledged])
            ->whereNull('parent_id')
            ->orderByRaw("case severity when 'critical' then 0 else 1 end")
            ->orderByDesc('last_seen_at')
            ->orderBy('id')
            ->limit(self::MAXIMUM_PROBLEMS)
            ->get();
    }

    /**
     * @return Collection<int, Channel>
     */
    private function digestChannels(Workspace $workspace): Collection
    {
        return Channel::query()
            ->where('workspace_id', $workspace->id)
            ->where('is_enabled', true)
            ->where('is_escalation', false)
            ->orderBy('id')
            ->get()
            ->toBase();
    }
}
