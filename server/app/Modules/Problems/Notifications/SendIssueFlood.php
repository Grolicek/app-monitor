<?php

declare(strict_types=1);

namespace App\Modules\Problems\Notifications;

use App\Core\Events\IssueFloodStarted;

final readonly class SendIssueFlood
{
    public function __construct(
        private ChannelSelector $channels,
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

        foreach ($this->channels->ordinary($project->workspace, $project->id, null) as $channel) {
            $this->deliveries->forMessage($channel, $message, "issue-flood:{$project->id}:".now()->format('YmdH'));
        }
    }
}
