<?php

declare(strict_types=1);

namespace App\Modules\Mail\Console;

use App\Modules\Mail\TestMessage;
use Illuminate\Console\Command;

final class SendTestMailCommand extends Command
{
    protected $signature = 'monitor:mail
        {address : Who receives the message}
        {--mailer= : Name of a mailer, the one in use when it is missing}';

    protected $description = 'Send one test message and explain a failure';

    public function handle(TestMessage $message): int
    {
        $address = (string) $this->argument('address');
        $mailer = (string) ($this->option('mailer') ?? config('mail.default'));

        if (filter_var($address, FILTER_VALIDATE_EMAIL) === false) {
            return $this->explain('This is not an email address.');
        }

        if (! is_array(config("mail.mailers.{$mailer}"))) {
            return $this->explain("There is no mailer with the name {$mailer}.");
        }

        $reason = $message->send($address, $mailer);

        if ($reason !== null) {
            return $this->explain($reason);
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
