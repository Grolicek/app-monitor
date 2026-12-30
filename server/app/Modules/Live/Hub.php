<?php

declare(strict_types=1);

namespace App\Modules\Live;

/**
 * Passes signals on to the open browsers. No method throws, because a signal must never disturb the work it reports.
 */
interface Hub
{
    public function isConfigured(): bool;

    /**
     * False while signals have nowhere to go, so that nobody prepares them in vain.
     */
    public function isReady(): bool;

    public function publish(string $topic, string $message): bool;
}
