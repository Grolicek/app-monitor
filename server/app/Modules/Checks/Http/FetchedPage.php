<?php

declare(strict_types=1);

namespace App\Modules\Checks\Http;

final readonly class FetchedPage
{
    public function __construct(
        public int $status,
        public string $body,
        public int $durationMilliseconds,
    ) {}
}
