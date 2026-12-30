<?php

declare(strict_types=1);

namespace Monitor\Laravel\Health;

final readonly class HealthResult
{
    private function __construct(
        public HealthStatus $status,
        public ?string $output,
        public int|float|string|bool|null $value,
        public ?string $unit,
    ) {}

    public static function pass(int|float|string|bool|null $value = null, ?string $unit = null, ?string $output = null): self
    {
        return new self(HealthStatus::Pass, $output, $value, $unit);
    }

    public static function warn(string $output, int|float|string|bool|null $value = null, ?string $unit = null): self
    {
        return new self(HealthStatus::Warn, $output, $value, $unit);
    }

    public static function fail(string $output, int|float|string|bool|null $value = null, ?string $unit = null): self
    {
        return new self(HealthStatus::Fail, $output, $value, $unit);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return array_filter([
            'status' => $this->status->value,
            'observedValue' => $this->value,
            'observedUnit' => $this->unit,
            'output' => $this->output,
        ], static fn (mixed $value): bool => $value !== null);
    }
}
