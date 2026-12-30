<?php

declare(strict_types=1);

namespace App\Modules\Live;

final readonly class NoHub implements Hub
{
    public function isConfigured(): bool
    {
        return false;
    }

    public function isReady(): bool
    {
        return false;
    }

    public function publish(string $topic, string $message): bool
    {
        return false;
    }
}
