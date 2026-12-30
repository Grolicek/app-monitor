<?php

declare(strict_types=1);

namespace App\Modules\Account\Notifications;

use App\Models\User;
use App\Modules\Account\Support\MailDelivery;
use Illuminate\Notifications\Messages\MailMessage;

final class PasswordChangedNotification extends AccountNotification
{
    public static function tell(User $user): void
    {
        if (MailDelivery::isConfigured()) {
            $user->notify(new self);
        }
    }

    public function toMail(object $notifiable): MailMessage
    {
        return $this->letter(__('Your password was changed'))
            ->line(__('The password of your account was changed, and every other session was signed out.'))
            ->line(__('If this was not you, choose a new password at once and tell an owner of your workspace.'))
            ->action(__('Choose a new password'), rtrim((string) config('app.url'), '/').'/forgot-password');
    }
}
