<?php

declare(strict_types=1);

namespace App\Modules\Problems\Detectors;

use App\Core\Contracts\Detector;
use App\Core\Data\ProblemReport;
use App\Core\Enums\ProblemKind;
use App\Core\Enums\Severity;
use App\Models\Environment;
use App\Models\Problem;
use App\Models\Queue;
use App\Modules\Problems\Evaluation\KeepsProblems;
use Carbon\CarbonImmutable;

final class StuckQueueDetector implements Detector, KeepsProblems
{
    private const int MEASUREMENT_VALID_MINUTES = 10;

    private const int FORGOTTEN_AFTER_HOURS = 24;

    public static function key(): string
    {
        return 'stuck_queue';
    }

    public function detect(Environment $environment): iterable
    {
        $queues = $environment->queues()
            ->where('oldest_due_seconds', '>', $environment->limit('queue_warning_seconds'))
            ->where('measured_at', '>=', now()->subMinutes(self::MEASUREMENT_VALID_MINUTES))
            ->orderBy('id')
            ->get();

        foreach ($queues as $queue) {
            $isCritical = $queue->oldest_due_seconds > $environment->limit('queue_critical_seconds');

            yield new ProblemReport(
                kind: ProblemKind::StuckQueue,
                fingerprint: $this->fingerprint($queue),
                title: __('problems.title.stuck_queue', ['queue' => $queue->name]),
                severity: $isCritical ? Severity::Critical : Severity::Warning,
                occurredAt: CarbonImmutable::now(),
                occurrences: 0,
                context: [
                    'facts' => Facts::of($environment)
                        ->text('waiting', $queue->waiting)
                        ->text('reserved', $queue->reserved)
                        ->duration('oldest_due', $queue->oldest_due_seconds)
                        ->time('last_heartbeat', $queue->last_heartbeat_at)
                        ->all(),
                ],
            );
        }
    }

    /**
     * A queue nobody measures says nothing about its jobs, so its problem waits for the next measurement for one day.
     */
    public function keeps(Environment $environment, Problem $problem): bool
    {
        $unmeasured = $environment->queues()
            ->where('measured_at', '<', now()->subMinutes(self::MEASUREMENT_VALID_MINUTES))
            ->where('measured_at', '>', now()->subHours(self::FORGOTTEN_AFTER_HOURS))
            ->get();

        return $unmeasured->contains(fn (Queue $queue): bool => $this->fingerprint($queue) === $problem->fingerprint);
    }

    private function fingerprint(Queue $queue): string
    {
        return self::key().':'.$queue->id;
    }
}
