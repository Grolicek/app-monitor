<?php

declare(strict_types=1);

namespace App\Modules\Mail;

use App\Modules\Mail\Graph\GraphFailure;
use App\Modules\Mail\Graph\GraphSettings;
use App\Modules\Mail\Graph\GraphToken;
use Illuminate\Mail\Mailer;
use Illuminate\Mail\MailManager;
use Symfony\Component\Mailer\Transport\Smtp\SmtpTransport;
use Throwable;

/** Signs in to the mail server without sending anything. */
final readonly class MailConnection
{
    public function __construct(private MailManager $mail, private GraphToken $token) {}

    /**
     * The reason why the server refuses this one, or null when it accepts it.
     */
    public function failure(): ?string
    {
        $name = (string) config('mail.default');

        try {
            $graph = GraphSettings::ofMailer($name);

            if ($graph !== null) {
                $this->askMicrosoft($graph);

                return null;
            }

            $mailer = $this->mail->mailer($name);
            $transport = $mailer instanceof Mailer ? $mailer->getSymfonyTransport() : null;

            if ($transport instanceof SmtpTransport) {
                $transport->start();
                $transport->stop();
            }
        } catch (Throwable $failure) {
            return MailFailureText::of($failure);
        }

        return null;
    }

    /**
     * @throws GraphFailure
     */
    private function askMicrosoft(GraphSettings $settings): void
    {
        $missing = $settings->missing();

        if ($missing !== []) {
            throw GraphFailure::incomplete($missing);
        }

        $this->token->get($settings);
    }
}
