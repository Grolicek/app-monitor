<?php

declare(strict_types=1);

namespace Monitor\Laravel\Tests\Fixtures;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use RuntimeException;

final class SendInvoice implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public function __construct(private readonly bool $fails = false) {}

    public function handle(): void
    {
        if ($this->fails) {
            throw new RuntimeException('The invoice has no customer');
        }
    }
}
