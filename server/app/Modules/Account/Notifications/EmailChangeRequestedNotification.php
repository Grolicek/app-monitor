<?php

declare(strict_types=1);

namespace App\Modules\Account\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class EmailChangeRequestedNotification extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $newAddress) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('Somebody wants to change the address of your account'))
            ->line(__('The new address should be :email.', ['email' => $this->newAddress]))
            ->line(__('You keep signing in with this address until the new one is confirmed.'))
            ->line(__('If this was not you, change your password. That also cancels the change.'));
    }
}
