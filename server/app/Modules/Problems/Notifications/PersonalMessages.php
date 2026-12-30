<?php

declare(strict_types=1);

namespace App\Modules\Problems\Notifications;

use App\Core\Data\ProblemMessage;
use App\Core\Enums\NotificationReason;
use App\Models\Membership;
use App\Models\NotificationDelivery;
use App\Models\Problem;
use App\Models\Project;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Writes the mail of one member at the moment of sending. A plan for a digest or a flood keeps only ids, so what the
 * member lost since then stays out.
 */
final readonly class PersonalMessages
{
    public function __construct(private MemberSelector $members, private MessageBuilder $messages) {}

    /**
     * @param  Collection<int, Problem>  $problems
     * @return array<string, mixed>
     */
    public static function digestPlan(Collection $problems, CarbonImmutable $newSince): array
    {
        return ['problemIds' => $problems->pluck('id')->all(), 'newSince' => $newSince->toIso8601String()];
    }

    /**
     * @return array<string, mixed>
     */
    public static function floodPlan(Project $project, int $limit): array
    {
        return ['projectId' => $project->id, 'limit' => $limit];
    }

    /**
     * Null when the member may not read it, does not want it anymore or nothing is left to say.
     */
    public function of(NotificationDelivery $delivery): ?ProblemMessage
    {
        $member = $delivery->membership;

        if ($member === null || ! $this->members->isReachable($member)) {
            return null;
        }

        return match (true) {
            $delivery->problem !== null => $this->ofProblem($member, $delivery->problem, $delivery->reason),
            $delivery->reason === NotificationReason::Digest => $this->ofDigest($member, $delivery->message ?? []),
            $delivery->reason === NotificationReason::IssueFlood => $this->ofFlood($member, $delivery->message ?? []),
            default => null,
        };
    }

    private function ofProblem(Membership $member, Problem $problem, NotificationReason $reason): ?ProblemMessage
    {
        $isCovered = $this->members->covers($member, $problem->environment->project_id, null);

        return $isCovered ? $this->messages->forProblem($problem, $reason, $member->user->locale) : null;
    }

    /**
     * @param  array<string, mixed>  $plan
     */
    private function ofDigest(Membership $member, array $plan): ?ProblemMessage
    {
        $ids = $plan['problemIds'] ?? [];
        $order = array_flip($ids);
        $problems = Problem::query()
            ->with('environment.project')
            ->whereHas('environment.project', fn ($project) => $project->where('workspace_id', $member->workspace_id))
            ->findMany($ids)
            ->toBase()
            ->filter(fn (Problem $problem): bool => $this->members->covers($member, $problem->environment->project_id, null))
            ->sortBy(fn (Problem $problem): int => $order[$problem->id])
            ->values();

        if ($problems->isEmpty()) {
            return null;
        }

        return $this->messages->digest($member->workspace, $problems, CarbonImmutable::parse($plan['newSince']), $member->user->locale);
    }

    /**
     * @param  array<string, mixed>  $plan
     */
    private function ofFlood(Membership $member, array $plan): ?ProblemMessage
    {
        $project = Project::query()->with('workspace')
            ->where('workspace_id', $member->workspace_id)
            ->find($plan['projectId'] ?? null);

        if ($project === null || ! $this->members->covers($member, $project->id, null)) {
            return null;
        }

        return $this->messages->issueFlood($project, (int) $plan['limit'], $member->user->locale);
    }
}
