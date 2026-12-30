<?php

declare(strict_types=1);

namespace App\Modules\Account\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

final class EmailChangeRequestedNotification extends AccountNotification
{
    public function __construct(public readonly string $newAddress) {}

    public function toMail(object $notifiable): MailMessage
    {
        return $this->letter(__('Somebody wants to change the address of your account'))
            ->line(__('The new address should be :email.', ['email' => $this->newAddress]))
            ->line(__('You keep signing in with this address until the new one is confirmed.'))
            ->line(__('If this was not you, change your password. That also cancels the change.'));
    }
}
