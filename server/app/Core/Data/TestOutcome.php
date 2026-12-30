<?php

declare(strict_types=1);

namespace App\Core\Data;

/**
 * The answer of a settings test. Its message and details are shown to people and therefore never hold a secret.
 */
final readonly class TestOutcome
{
    /**
     * @param  list<array{label: string, value: string}>  $details
     */
    private function __construct(
        public bool $isOk,
        public string $message,
        public array $details,
    ) {}

    /**
     * @param  list<array{label: string, value: string}>  $details
     */
    public static function passed(string $message, array $details = []): self
    {
        return new self(true, $message, $details);
    }

    /**
     * @param  list<array{label: string, value: string}>  $details
     */
    public static function failed(string $message, array $details = []): self
    {
        return new self(false, $message, $details);
    }

    /**
     * @return array{isOk: bool, message: string, details: list<array{label: string, value: string}>}
     */
    public function toArray(): array
    {
        return ['isOk' => $this->isOk, 'message' => $this->message, 'details' => $this->details];
    }
}
