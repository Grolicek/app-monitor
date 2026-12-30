<?php

declare(strict_types=1);

namespace App\Modules\Account\Actions;

use App\Core\Enums\Severity;
use App\Models\Membership;
use App\Models\Project;
use Illuminate\Validation\ValidationException;

/**
 * The mail a member receives about problems. It never reaches further than the projects the member sees.
 */
final class NotificationSettings
{
    /**
     * A chosen list without a project notifies about nothing, so it turns the mail off.
     *
     * @param  array{isEnabled?: bool, minimumSeverity?: string, projectIds?: list<int>|null}  $input
     */
    public function change(Membership $membership, array $input, string $projectField): void
    {
        if (array_key_exists('projectIds', $input)) {
            $this->chooseProjects($membership, $input['projectIds'], $projectField);
        }

        $membership->update([
            'is_notified' => ($input['isEnabled'] ?? $membership->is_notified) && $membership->hasNotifiedProjects(),
            'notified_severity' => Severity::from($input['minimumSeverity'] ?? $membership->notified_severity->value),
        ]);
    }

    /**
     * Drops the chosen projects that the member lost.
     */
    public function shrinkToAccess(Membership $membership): void
    {
        $visibleIds = $membership->visibleProjectIds();

        if ($visibleIds === null || $membership->is_notified_of_all_projects) {
            return;
        }

        $membership->notificationProjects()->sync(array_intersect($membership->notificationProjects()->pluck('projects.id')->all(), $visibleIds));
        $membership->unsetRelation('notificationProjects');
        $membership->update(['is_notified' => $membership->is_notified && $membership->hasNotifiedProjects()]);
    }

    /** @param  list<int>|null  $ids */
    private function chooseProjects(Membership $membership, ?array $ids, string $field): void
    {
        if ($ids !== null) {
            $this->ensureVisible($membership, $ids, $field);
        }

        $membership->notificationProjects()->sync($ids ?? []);
        $membership->unsetRelation('notificationProjects');
        $membership->update(['is_notified_of_all_projects' => $ids === null]);
    }

    /** @param  list<int>  $ids */
    private function ensureVisible(Membership $membership, array $ids, string $field): void
    {
        $visibleIds = $membership->visibleProjectIds()
            ?? Project::query()->where('workspace_id', $membership->workspace_id)->whereKey($ids)->pluck('id')->all();

        if (array_diff($ids, $visibleIds) !== []) {
            throw ValidationException::withMessages([$field => __('Choose projects that this person can see.')]);
        }
    }
}
