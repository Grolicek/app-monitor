<?php

declare(strict_types=1);

namespace App\Core\Status;

use App\Core\Enums\ServiceStatus;
use App\Models\Environment;
use App\Models\Service;
use Illuminate\Support\Collection;

final class EnvironmentStatus
{
    /**
     * @param  Collection<int, Service>  $services
     * @param  list<int>  $mutedServiceIds  Services whose own trouble somebody muted.
     */
    public static function of(
        Environment $environment,
        Collection $services,
        int $criticalProblems,
        int $warningProblems,
        array $mutedServiceIds,
    ): ServiceStatus {
        $statuses = $services
            ->reject(fn (Service $service): bool => in_array($service->id, $mutedServiceIds, true))
            ->pluck('status');
        $hasData = $environment->last_event_at !== null
            || $services->contains(fn (Service $service): bool => $service->status !== ServiceStatus::Unknown);

        return match (true) {
            $criticalProblems > 0, $statuses->contains(ServiceStatus::Critical) => ServiceStatus::Critical,
            $warningProblems > 0, $statuses->contains(ServiceStatus::Warning) => ServiceStatus::Warning,
            $statuses->contains(ServiceStatus::Silent) => ServiceStatus::Silent,
            $hasData => ServiceStatus::Ok,
            default => ServiceStatus::Unknown,
        };
    }
}
