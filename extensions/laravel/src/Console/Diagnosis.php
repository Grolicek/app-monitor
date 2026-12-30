<?php

declare(strict_types=1);

namespace Monitor\Laravel\Console;

final readonly class Diagnosis
{
    public function __construct(
        public string $subject,
        public bool $isGood,
        public string $explanation,
        public bool $isRequired = true,
    ) {}
}
