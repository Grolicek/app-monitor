<?php

declare(strict_types=1);

namespace App\Modules\Mail\Console;

use App\Modules\Account\Support\MailDelivery;
use App\Modules\Mail\Graph\GraphFailure;
use App\Modules\Mail\Graph\GraphSettings;
use App\Modules\Mail\MailFailureText;
use Illuminate\Console\Command;
use Illuminate\Contracts\Mail\Factory;
use Illuminate\Mail\Message;
use Throwable;

final class SendTestMailCommand extends Command
{
    protected $signature = 'monitor:mail
        {address : Who receives the message}
        {--mailer= : Name of a mailer, the one of MAIL_MAILER when it is missing}';

    protected $description = 'Send one test message and explain a failure';

    public function handle(Factory $mail): int
    {
        $address = (string) $this->argument('address');
        $mailer = (string) ($this->option('mailer') ?? config('mail.default'));

        if (filter_var($address, FILTER_VALIDATE_EMAIL) === false) {
            return $this->explain('This is not an email address.');
        }

        if (! is_array(config("mail.mailers.{$mailer}"))) {
            return $this->explain("There is no mailer with the name {$mailer}.");
        }

        if (! MailDelivery::isConfigured($mailer)) {
            $missing = GraphSettings::ofMailer($mailer)?->missing() ?? [];

            return $this->explain($missing === []
                ? "The mailer {$mailer} sends nothing. Set MAIL_MAILER to smtp or graph."
                : GraphFailure::incomplete($missing)->getMessage());
        }

        try {
            $mail->mailer($mailer)->raw(
                __('This message proves that the server can send mail. There is nothing to do.'),
                fn (Message $message) => $message->to($address)->subject(__('Test message')),
            );
        } catch (Throwable $failure) {
            return $this->explain(MailFailureText::of($failure));
        }

        $this->components->info("The mailer {$mailer} accepted the message for {$address}.");

        return self::SUCCESS;
    }

    private function explain(string $reason): int
    {
        $this->components->error($reason);

        return self::FAILURE;
    }
}
