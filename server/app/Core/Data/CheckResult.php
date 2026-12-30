<?php

declare(strict_types=1);

namespace App\Core\Data;

use App\Core\Enums\ServiceStatus;

final readonly class CheckResult
{
    /**
     * @param  array<string, mixed>  $details
     */
    public function __construct(
        public ServiceStatus $status,
        public string $summary,
        public ?int $durationMilliseconds = null,
        public array $details = [],
    ) {}
}
