<?php

declare(strict_types=1);

namespace App\Modules\Account\Notifications;

use App\Modules\Account\Actions\AccountLinks;
use Illuminate\Notifications\Messages\MailMessage;
use SensitiveParameter;

final class ConfirmEmailNotification extends AccountNotification
{
    public function __construct(#[SensitiveParameter] public readonly string $url) {}

    public function toMail(object $notifiable): MailMessage
    {
        return $this->letter(__('Confirm your email address'))
            ->line(__('Confirm that this address belongs to your account.'))
            ->action(__('Confirm address'), $this->url)
            ->line(__('The link works for :count hours. You have to be signed in to your account.', ['count' => AccountLinks::CONFIRMATION_HOURS]))
            ->line(__('If you did not ask for this, you can ignore this message.'));
    }
}
