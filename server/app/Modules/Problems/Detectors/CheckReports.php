<?php

declare(strict_types=1);

namespace App\Modules\Problems\Detectors;

use App\Core\Data\ProblemReport;
use App\Core\Enums\ProblemKind;
use App\Core\Enums\ServiceStatus;
use App\Core\Enums\Severity;
use App\Models\Check;
use App\Models\Environment;
use App\Models\Problem;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

final class CheckReports
{
    /**
     * @return Builder<Check>
     */
    public function failing(Environment $environment): Builder
    {
        return Check::query()
            ->where('environment_id', $environment->id)
            ->where('is_enabled', true)
            ->whereIn('last_status', [ServiceStatus::Warning, ServiceStatus::Critical])
            ->where('consecutive_failures', '>', 0)
            ->orderBy('id');
    }

    /**
     * An active check that failed too rarely or could not be run at all proves no recovery.
     */
    public function isUndecided(Environment $environment, string $key, Problem $problem): bool
    {
        return Check::query()
            ->where('environment_id', $environment->id)
            ->where('is_enabled', true)
            ->whereNot('last_status', ServiceStatus::Ok)
            ->whereKey((int) substr($problem->fingerprint, strlen($key) + 1))
            ->exists();
    }

    public function make(Environment $environment, Check $check, ProblemKind $kind, string $fingerprint, Severity $severity): ProblemReport
    {
        return new ProblemReport(
            kind: $kind,
            fingerprint: $fingerprint,
            title: __("problems.title.{$kind->value}", ['check' => $check->name]),
            severity: $severity,
            occurredAt: CarbonImmutable::now(),
            serviceId: $check->service_id,
            occurrences: 0,
            context: array_filter([
                'message' => $check->last_summary,
                'facts' => Facts::of($environment)->time('last_check', $check->last_run_at)->all(),
            ]),
        );
    }
}
