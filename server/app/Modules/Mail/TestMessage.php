<?php

declare(strict_types=1);

namespace App\Modules\Mail;

use App\Modules\Account\Support\MailDelivery;
use App\Modules\Mail\Graph\GraphFailure;
use App\Modules\Mail\Graph\GraphSettings;
use Illuminate\Contracts\Mail\Factory;
use Illuminate\Mail\Message;
use Throwable;

final readonly class TestMessage
{
    public function __construct(private Factory $mail) {}

    /**
     * The reason why nothing was sent, or null after a success.
     */
    public function send(string $address, string $mailer): ?string
    {
        if (! MailDelivery::isConfigured($mailer)) {
            $missing = GraphSettings::ofMailer($mailer)?->missing() ?? [];

            return $missing === []
                ? __('Mail is turned off, so this sends nothing. Choose a mail server or Microsoft 365 first.')
                : GraphFailure::incomplete($missing)->getMessage();
        }

        try {
            $this->mail->mailer($mailer)->raw(
                __('This message proves that the server can send mail. There is nothing to do.'),
                fn (Message $message) => $message->to($address)->subject(__('Test message')),
            );
        } catch (Throwable $failure) {
            return MailFailureText::of($failure);
        }

        return null;
    }
}
