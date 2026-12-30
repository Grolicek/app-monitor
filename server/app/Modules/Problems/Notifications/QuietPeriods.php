<?php

declare(strict_types=1);

namespace App\Modules\Problems\Notifications;

use App\Models\Problem;
use App\Models\Release;
use Carbon\CarbonImmutable;

/**
 * Maintenance silences everything of an environment or a service. A release silences only availability problems.
 */
final class QuietPeriods
{
    public function covers(Problem $problem): bool
    {
        if ($problem->service?->quiet_until?->isFuture() ?? false) {
            return true;
        }

        $releaseQuietUntil = $this->quietUntilAfterRelease($problem->environment_id);
        $environmentQuietUntil = $problem->environment->quiet_until;
        $isMaintained = $problem->environment->isQuiet()
            && ($releaseQuietUntil === null || $environmentQuietUntil->isAfter($releaseQuietUntil));

        if ($isMaintained) {
            return true;
        }

        return $problem->kind->isAvailabilityProblem() && ($releaseQuietUntil?->isFuture() ?? false);
    }

    private function quietUntilAfterRelease(int $environmentId): ?CarbonImmutable
    {
        $release = Release::query()->where('environment_id', $environmentId)->latest('deployed_at')->first();

        return $release?->deployed_at->addMinutes((int) config('monitor.notifications.quiet_minutes_after_release'));
    }
}
