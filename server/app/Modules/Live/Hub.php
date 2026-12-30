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

    /** @param  non-empty-list<string>  $topics  Everybody who listens to one of them hears the message once. */
    public function publish(array $topics, string $message): bool;
}
