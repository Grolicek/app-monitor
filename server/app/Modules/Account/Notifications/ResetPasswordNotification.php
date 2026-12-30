<?php

declare(strict_types=1);

namespace App\Modules\Account\Notifications;

use App\Models\User;
use App\Modules\Account\Actions\PasswordLink;
use Illuminate\Notifications\Messages\MailMessage;
use SensitiveParameter;

final class ResetPasswordNotification extends AccountNotification
{
    public function __construct(#[SensitiveParameter] public readonly string $token) {}

    /** @param  User  $notifiable */
    public function toMail(object $notifiable): MailMessage
    {
        return $this->letter(__('Choose a new password'))
            ->line(__('Somebody asked for a new password for your account.'))
            ->action(__('Choose password'), PasswordLink::address($notifiable, $this->token))
            ->line(__('The link works once and for :count minutes.', ['count' => config('auth.passwords.users.expire')]))
            ->line(__('If you did not ask for this, you can ignore this message. Your password stays as it is.'));
    }
}
