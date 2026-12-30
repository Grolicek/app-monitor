<?php

declare(strict_types=1);

namespace App\Core\Data;

final readonly class IssueReference
{
    public function __construct(
        public string $externalId,
        public string $url,
        public bool $isOpen = true,
    ) {}
}
