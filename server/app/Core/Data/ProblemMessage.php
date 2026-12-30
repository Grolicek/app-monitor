<?php

declare(strict_types=1);

namespace App\Core\Data;

use App\Core\Enums\NotificationReason;
use App\Core\Enums\ProblemKind;
use App\Core\Enums\ProblemState;
use App\Core\Enums\Severity;

final readonly class ProblemMessage
{
    /**
     * @param  list<array{label: string, value: string}>  $facts
     * @param  array{project: string, environment: string, isProduction: bool, service: string|null}|null  $place
     * @param  list<array{title: string, severity: string, place: string, note: string, url: string}>  $items
     */
    public function __construct(
        public NotificationReason $reason,
        public string $title,
        public string $summary,
        public ?Severity $severity = null,
        public ?string $url = null,
        public array $facts = [],
        public ?int $problemId = null,
        public ?array $place = null,
        public array $items = [],
        public string $locale = 'en',
        public ?ProblemKind $kind = null,
        public ?ProblemState $state = null,
        public ?int $occurrences = null,
    ) {}
}
