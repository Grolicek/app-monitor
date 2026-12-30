<?php

declare(strict_types=1);

namespace App\Modules\Problems\Detectors;

use App\Core\Contracts\Detector;
use App\Core\Enums\ProblemKind;
use App\Core\Enums\ServiceStatus;
use App\Core\Enums\Severity;
use App\Models\Check;
use App\Models\Environment;
use App\Models\Problem;
use App\Modules\Problems\Evaluation\KeepsProblems;

final readonly class CheckDetector implements Detector, KeepsProblems
{
    private const string HEALTH_REPORT_TYPE = 'health';

    private const int MINIMUM_FAILURES = 2;

    private const int SECONDS_PER_MINUTE = 60;

    public function __construct(private CheckReports $reports) {}

    public static function key(): string
    {
        return 'check';
    }

    public function detect(Environment $environment): iterable
    {
        $checks = $this->reports->failing($environment)->whereNot('type', CertificateDetector::CHECK_TYPE)->get();

        foreach ($checks as $check) {
            if ($check->consecutive_failures < $this->requiredFailures($environment, $check)) {
                continue;
            }

            yield $this->reports->make(
                $environment,
                $check,
                ProblemKind::Check,
                self::key().':'.$check->id,
                $check->last_status === ServiceStatus::Critical ? Severity::Critical : Severity::Warning,
            );
        }
    }

    public function keeps(Environment $environment, Problem $problem): bool
    {
        return $this->reports->isUndecided($environment, self::key(), $problem);
    }

    /**
     * Translate the limit in minutes into failures in a row. A single failure never opens a problem.
     */
    private function requiredFailures(Environment $environment, Check $check): int
    {
        $limit = match (true) {
            $check->last_status === ServiceStatus::Warning => 'health_warning_minutes',
            $check->type === self::HEALTH_REPORT_TYPE => 'health_critical_minutes',
            default => 'silence_minutes',
        };

        $seconds = $environment->limit($limit) * self::SECONDS_PER_MINUTE;

        return max(self::MINIMUM_FAILURES, (int) ceil($seconds / max(1, $check->interval_seconds)));
    }
}
