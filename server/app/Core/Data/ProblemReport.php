<?php

declare(strict_types=1);

namespace App\Core\Data;

use App\Core\Enums\ProblemKind;
use App\Core\Enums\Severity;
use Carbon\CarbonImmutable;

final readonly class ProblemReport
{
    /**
     * @param  string  $fingerprint  Unique per environment and stable across repeats. It starts with the detector key and a colon.
     * @param  int  $occurrences  New occurrences this report adds, 0 when a known condition merely persists.
     * @param  array<string, mixed>  $context  Facts shown on the problem page, free of personal data.
     * @param  string|null  $explainedBy  Fingerprint of the problem that causes this one, which then speaks for both.
     * @param  bool  $awaitsExplanation  The cause is likely on its way, so an alert waits a moment for it.
     */
    public function __construct(
        public ProblemKind $kind,
        public string $fingerprint,
        public string $title,
        public Severity $severity,
        public CarbonImmutable $occurredAt,
        public ?int $serviceId = null,
        public ?string $release = null,
        public int $occurrences = 1,
        public array $context = [],
        public ?string $explainedBy = null,
        public bool $awaitsExplanation = false,
    ) {}
}
