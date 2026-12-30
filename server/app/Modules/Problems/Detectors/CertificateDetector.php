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

/**
 * The check itself compares the days that are left with the limits of the environment.
 */
final readonly class CertificateDetector implements Detector, KeepsProblems
{
    public const string CHECK_TYPE = 'certificate';

    private const int CONFIRMED_AFTER = 2;

    public function __construct(private CheckReports $reports) {}

    public static function key(): string
    {
        return 'certificate';
    }

    /**
     * An unreadable certificate looks like an expired one, so the first critical result is only a warning.
     */
    public function detect(Environment $environment): iterable
    {
        $checks = $this->reports->failing($environment)->where('type', self::CHECK_TYPE)->get();

        foreach ($checks as $check) {
            $isConfirmed = $check->last_status === ServiceStatus::Critical && $check->consecutive_failures >= self::CONFIRMED_AFTER;

            yield $this->reports->make(
                $environment,
                $check,
                ProblemKind::Certificate,
                $this->fingerprint($check),
                $isConfirmed ? Severity::Critical : Severity::Warning,
            );
        }
    }

    public function keeps(Environment $environment, Problem $problem): bool
    {
        return $this->reports->isUndecided($environment, self::key(), $problem);
    }

    private function fingerprint(Check $check): string
    {
        return self::key().':'.$check->id;
    }
}
