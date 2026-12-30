<?php

declare(strict_types=1);

namespace Monitor\Laravel\Tests\Fixtures;

use Monitor\Laravel\Sending\Delivery;

final class MemoryDelivery implements Delivery
{
    /** @var list<list<array<string, mixed>>> */
    public array $messages = [];

    public bool $isWorking = true;

    public function send(string $records): bool
    {
        $this->messages[] = json_decode($records, true, flags: JSON_THROW_ON_ERROR);

        return $this->isWorking;
    }

    public function isAlive(): bool
    {
        return $this->isWorking;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function records(?string $type = null): array
    {
        return array_values(array_filter(
            array_merge(...$this->messages),
            static fn (array $record): bool => $type === null || $record['t'] === $type,
        ));
    }
}
