<?php

declare(strict_types=1);

namespace Monitor\Laravel\Reactions;

final readonly class Problem
{
    public function __construct(
        public int $id,
        public string $title,
        public ?string $kind,
        public ?string $severity,
        public ?string $state,
        public ?int $occurrences,
        public ?string $url,
    ) {}

    public function isCritical(): bool
    {
        return $this->severity === 'critical';
    }
}
