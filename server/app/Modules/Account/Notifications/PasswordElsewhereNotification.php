<?php

declare(strict_types=1);

namespace App\Modules\Account\Notifications;

use App\Modules\Account\Support\MailText;
use App\Modules\Account\Support\PasswordPlace;
use Illuminate\Notifications\Messages\MailMessage;

/** Answers a request for a new password when this server has none to change, so nobody waits for a link in vain. */
final class PasswordElsewhereNotification extends AccountNotification
{
    public function __construct(public readonly ?PasswordPlace $place, public readonly bool $isInvited = false) {}

    public function toMail(object $notifiable): MailMessage
    {
        $names = ['label' => MailText::name($this->place->label ?? ''), 'product' => MailText::name((string) config('monitor.product.name'))];
        $message = $this->letter(match (true) {
            $this->isInvited => __('Your invitation is still open'),
            $this->place === null => __('Passwords are turned off in :product', $names),
            default => __('Change your password in :label', $names),
        })->line(__('Somebody asked for a new password for your account in :product.', $names));

        if ($this->isInvited) {
            $message->line(__('You have not accepted your invitation yet, so there is no password to change. Open the link in the invitation, or ask the person who invited you to send it again.'));
        } elseif ($this->place === null) {
            $message->line(__('Nobody signs in with a password of :product any more. Ask an administrator how you sign in.', $names));
        } else {
            $message->line(__('You sign in with :label, so your password is kept there and :product cannot change it.', $names));

            if ($this->place->url === null) {
                $message->line(__('Ask the people who look after :label for a new password. It then works here as well.', $names));
            } else {
                $message->line(__('Choose a new password there. It then works here as well.'))
                    ->action(__('Change password'), $this->place->url);
            }
        }

        return $message->line(__('If you did not ask for this, you can ignore this message. Nothing was changed.'));
    }
}
