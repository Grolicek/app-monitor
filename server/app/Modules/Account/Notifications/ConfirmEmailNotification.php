<?php

declare(strict_types=1);

namespace App\Modules\Account\Notifications;

use App\Modules\Account\Actions\AccountLinks;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use SensitiveParameter;

final class ConfirmEmailNotification extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(#[SensitiveParameter] public readonly string $url) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('Confirm your email address'))
            ->line(__('Confirm that this address belongs to your account.'))
            ->action(__('Confirm address'), $this->url)
            ->line(__('The link works for :count hours. You have to be signed in to your account.', ['count' => AccountLinks::CONFIRMATION_HOURS]))
            ->line(__('If you did not ask for this, you can ignore this message.'));
    }
}
