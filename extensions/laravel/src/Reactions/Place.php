<?php

declare(strict_types=1);

namespace Monitor\Laravel\Reactions;

final readonly class Place
{
    public function __construct(
        public ?string $project,
        public ?string $environment,
        public ?string $service,
    ) {}
}
