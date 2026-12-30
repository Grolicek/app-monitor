<?php

declare(strict_types=1);

namespace App\Modules\Account\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

final class EmailChangedNotification extends AccountNotification
{
    public function __construct(public readonly string $newAddress) {}

    public function toMail(object $notifiable): MailMessage
    {
        return $this->letter(__('The address of your account was changed'))
            ->line(__('You sign in with :email from now on.', ['email' => $this->newAddress]))
            ->line(__('If this was not you, tell an owner of your workspace at once.'));
    }
}
