<?php

declare(strict_types=1);

namespace Monitor\Laravel\Sending;

interface Delivery
{
    /**
     * Hand over a JSON array of records without ever throwing.
     */
    public function send(string $records): bool;

    /**
     * Ask the agent for a sign of life.
     */
    public function isAlive(): bool;
}
