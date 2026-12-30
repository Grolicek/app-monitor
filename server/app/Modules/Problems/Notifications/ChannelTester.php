<?php

declare(strict_types=1);

namespace App\Modules\Problems\Notifications;

use App\Core\Contracts\Channel as ChannelContract;
use App\Core\ModuleRegistry;
use App\Models\Channel;
use App\Modules\Problems\Channels\DeliveryFailed;

final readonly class ChannelTester
{
    public function __construct(private ModuleRegistry $modules, private MessageBuilder $messages) {}

    /**
     * Send a test message at once. The message of the exception may be shown to the person.
     *
     * @throws DeliveryFailed
     */
    public function send(Channel $channel): void
    {
        if ($channel->workspace->isDemo()) {
            throw new DeliveryFailed(__('The demo workspace sends nothing.'));
        }

        $message = $this->messages->test($channel);

        try {
            $this->modules->get(ChannelContract::class, $channel->type)->send($channel->config, $message);
        } catch (DeliveryFailed $exception) {
            $channel->update(['last_error' => $exception->getMessage()]);

            throw $exception;
        }

        $channel->update(['last_delivered_at' => now(), 'last_error' => null]);
    }
}
