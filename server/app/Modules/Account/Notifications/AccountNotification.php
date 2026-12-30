<?php

declare(strict_types=1);

namespace App\Modules\Account\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Symfony\Component\Mime\Email;

/** A mail about an account, in the look that every mail shares. */
abstract class AccountNotification extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    /** @return list<string> */
    final public function via(object $notifiable): array
    {
        return ['mail'];
    }

    abstract public function toMail(object $notifiable): MailMessage;

    protected function letter(string $subject): MailMessage
    {
        return (new MailMessage)
            ->subject($subject)
            ->view(['mail.letter', 'mail.letter-text'])
            ->withSymfonyMessage(function (Email $message): void {
                $message->getHeaders()->addTextHeader('Auto-Submitted', 'auto-generated');
            });
    }
}
