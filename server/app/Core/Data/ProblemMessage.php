<?php

declare(strict_types=1);

namespace App\Core\Data;

use App\Core\Enums\NotificationReason;
use App\Core\Enums\Severity;

final readonly class ProblemMessage
{
    /**
     * @param  list<array{label: string, value: string}>  $facts
     */
    public function __construct(
        public NotificationReason $reason,
        public string $title,
        public string $summary,
        public ?Severity $severity = null,
        public ?string $url = null,
        public array $facts = [],
        public ?int $problemId = null,
    ) {}
}
