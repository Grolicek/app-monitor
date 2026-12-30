<?php

declare(strict_types=1);

namespace App\Modules\Problems\Notifications;

use App\Core\Enums\Severity;
use App\Models\Channel;
use App\Models\Workspace;
use Illuminate\Support\Collection;

final class ChannelSelector
{
    /**
     * @return Collection<int, Channel>
     */
    public function ordinary(Workspace $workspace, int $projectId, ?Severity $severity): Collection
    {
        return $this->matching($workspace, $projectId, $severity, isEscalation: false);
    }

    /**
     * @return Collection<int, Channel>
     */
    public function escalation(Workspace $workspace, int $projectId, Severity $severity): Collection
    {
        return $this->matching($workspace, $projectId, $severity, isEscalation: true);
    }

    public function covers(Channel $channel, int $projectId, ?Severity $severity): bool
    {
        $projectIds = $channel->project_ids ?? [];
        $isProjectCovered = $projectIds === [] || in_array($projectId, array_map(intval(...), $projectIds), true);

        return $isProjectCovered && ($severity === null || $severity->isAtLeast($channel->minimum_severity));
    }

    /**
     * @return Collection<int, Channel>
     */
    private function matching(Workspace $workspace, int $projectId, ?Severity $severity, bool $isEscalation): Collection
    {
        return Channel::query()
            ->where('workspace_id', $workspace->id)
            ->where('is_enabled', true)
            ->where('is_escalation', $isEscalation)
            ->orderBy('id')
            ->get()
            ->filter(fn (Channel $channel): bool => $this->covers($channel, $projectId, $severity))
            ->values();
    }
}
