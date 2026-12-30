<?php

declare(strict_types=1);

namespace App\Modules\Problems\Detectors;

use App\Core\Contracts\Detector;
use App\Core\Data\ProblemReport;
use App\Core\Enums\ProblemKind;
use App\Core\Enums\ServiceStatus;
use App\Core\Enums\Severity;
use App\Models\Environment;
use App\Models\Problem;
use App\Models\Service;
use App\Modules\Problems\Evaluation\KeepsProblems;
use Carbon\CarbonImmutable;

final class HealthDetector implements Detector, KeepsProblems
{
    private const int MAXIMUM_NAMED_CHECKS = 3;

    public static function key(): string
    {
        return 'health';
    }

    public function detect(Environment $environment): iterable
    {
        $criticalSince = now()->subMinutes((int) $environment->limit('health_critical_minutes'));
        $warningSince = now()->subMinutes((int) $environment->limit('health_warning_minutes'));

        $services = $environment->services()
            ->where(function ($query) use ($criticalSince, $warningSince): void {
                $query
                    ->where(fn ($failing) => $failing->where('status', ServiceStatus::Critical)->where('status_since', '<=', $criticalSince))
                    ->orWhere(fn ($warning) => $warning->where('status', ServiceStatus::Warning)->where('status_since', '<=', $warningSince));
            })
            ->orderBy('id')
            ->get();

        foreach ($services as $service) {
            yield $this->report($environment, $service);
        }
    }

    /**
     * Only a passing report ends the problem. Silence or a short change of the status proves nothing.
     */
    public function keeps(Environment $environment, Problem $problem): bool
    {
        return $problem->service !== null && $problem->service->status !== ServiceStatus::Ok;
    }

    private function report(Environment $environment, Service $service): ProblemReport
    {
        $severity = $service->status === ServiceStatus::Critical ? Severity::Critical : Severity::Warning;
        $failing = $this->failingChecks($service);
        $names = implode(', ', array_slice(array_column($failing, 'name'), 0, self::MAXIMUM_NAMED_CHECKS));
        $title = "problems.title.health_{$severity->value}".($names === '' ? '' : '_named');
        $facts = Facts::of($environment)->time('last_contact', $service->last_seen_at)->all();

        foreach ($failing as $check) {
            $facts[] = ['label' => $check['name'], 'value' => $check['detail']];
        }

        return new ProblemReport(
            kind: ProblemKind::Health,
            fingerprint: self::key().':'.$service->id,
            title: __($title, ['service' => $service->name, 'checks' => $names]),
            severity: $severity,
            occurredAt: CarbonImmutable::now(),
            serviceId: $service->id,
            release: $service->release,
            occurrences: 0,
            context: array_filter([
                'message' => $failing[0]['output'] ?? null,
                'facts' => $facts,
            ]),
        );
    }

    /**
     * The worst checks come first.
     *
     * @return list<array{name: string, detail: string, output: string|null}>
     */
    private function failingChecks(Service $service): array
    {
        $critical = [];
        $warning = [];

        foreach ($service->health ?? [] as $check) {
            $status = ServiceStatus::tryFrom((string) ($check['status'] ?? ''));

            if (! in_array($status, [ServiceStatus::Critical, ServiceStatus::Warning], true)) {
                continue;
            }

            $parts = array_filter([$check['value'] ?? null, $check['output'] ?? null], fn (?string $part): bool => $part !== null && $part !== '');
            $entry = [
                'name' => (string) ($check['name'] ?? ''),
                'detail' => $parts === [] ? __("notifications.severity.{$status->value}") : implode(', ', $parts),
                'output' => $check['output'] ?? null,
            ];

            if ($status === ServiceStatus::Critical) {
                $critical[] = $entry;
            } else {
                $warning[] = $entry;
            }
        }

        return [...$critical, ...$warning];
    }
}
