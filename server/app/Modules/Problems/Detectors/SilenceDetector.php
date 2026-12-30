<?php

declare(strict_types=1);

namespace App\Modules\Problems\Detectors;

use App\Core\Contracts\Detector;
use App\Core\Data\ProblemReport;
use App\Core\Enums\ProblemKind;
use App\Core\Enums\ServiceStatus;
use App\Core\Enums\Severity;
use App\Models\Environment;
use App\Models\Service;
use App\Modules\Problems\Evaluation\EvaluationState;
use Carbon\CarbonImmutable;

final class SilenceDetector implements Detector
{
    private const int SECONDS_PER_MINUTE = 60;

    private const string HEARTBEAT_ENTRY = 'heartbeat';

    public static function key(): string
    {
        return 'silence';
    }

    public function detect(Environment $environment): iterable
    {
        $limitSeconds = (int) ($environment->limit('silence_minutes') * self::SECONDS_PER_MINUTE);
        $resumedAt = EvaluationState::of($environment)->resumed_at;

        $services = $environment->services()
            ->whereNotNull('expected_every_seconds')
            ->whereNotNull('last_seen_at')
            ->whereRaw(
                "greatest(last_seen_at, cast(? as timestamptz)) + (expected_every_seconds + ?) * interval '1 second' < ?",
                [$resumedAt?->toIso8601String(), $limitSeconds, now()->toIso8601String()],
            )
            ->orderBy('id')
            ->get();

        foreach ($services as $service) {
            $this->markSilent($service);

            yield new ProblemReport(
                kind: ProblemKind::Silence,
                fingerprint: self::key().':'.$service->id,
                title: __('problems.title.silence', ['service' => $service->name]),
                severity: Severity::Critical,
                occurredAt: CarbonImmutable::now(),
                serviceId: $service->id,
                release: $service->release,
                occurrences: 0,
                context: [
                    'facts' => Facts::of($environment)
                        ->time('last_contact', $service->last_seen_at)
                        ->duration('expected_every', $service->expected_every_seconds)
                        ->all(),
                ],
            );
        }
    }

    /**
     * A probe that finds the service down reports more than its silence, so that verdict stays.
     */
    private function markSilent(Service $service): void
    {
        $reportedEntries = array_diff(array_column($service->health ?? [], 'name'), [self::HEARTBEAT_ENTRY]);

        if ($service->status === ServiceStatus::Critical && $reportedEntries !== []) {
            return;
        }

        Service::query()
            ->whereKey($service->id)
            ->whereNot('status', ServiceStatus::Silent)
            ->where('last_seen_at', $service->last_seen_at)
            ->update(['status' => ServiceStatus::Silent, 'status_since' => now()]);
    }
}
