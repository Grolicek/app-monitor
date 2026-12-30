<?php

declare(strict_types=1);

namespace App\Modules\Problems\Notifications;

use App\Core\Enums\NotificationReason;
use App\Core\Events\IssueFloodStarted;

final readonly class SendIssueFlood
{
    public function __construct(
        private ChannelSelector $channels,
        private MemberSelector $members,
        private DeliveryPlanner $deliveries,
        private MessageBuilder $messages,
    ) {}

    public function handle(IssueFloodStarted $event): void
    {
        $project = $event->project;

        if ($project->observe_only) {
            return;
        }

        $message = $this->messages->issueFlood($project, $event->maximumPerHour);

        $key = "issue-flood:{$project->id}:".now()->format('YmdH');
        $channels = $this->channels->ordinary($project->workspace, $project->id, null);

        foreach ($channels as $channel) {
            $this->deliveries->forMessage($channel, $message, $key);
        }

        foreach ($this->members->ordinary($project->workspace, $project->id, null) as $member) {
            $this->deliveries->forMember(
                $member,
                NotificationReason::IssueFlood,
                PersonalMessages::floodPlan($project, $event->maximumPerHour),
                $key,
                SharedAddresses::reach($channels, $member),
            );
        }
    }
}
