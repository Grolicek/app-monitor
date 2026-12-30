<?php

declare(strict_types=1);

namespace App\Modules\Mail;

use App\Modules\Mail\Console\SendTestMailCommand;
use App\Modules\Mail\Graph\GraphSettings;
use App\Modules\Mail\Graph\GraphTransport;
use Illuminate\Mail\MailManager;
use Illuminate\Support\ServiceProvider;
use SensitiveParameter;

final class MailServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->commands([SendTestMailCommand::class]);

        $this->callAfterResolving('mail.manager', function (MailManager $mail): void {
            $mail->extend('graph', fn (#[SensitiveParameter] array $config): GraphTransport => $this->app->make(GraphTransport::class, [
                'settings' => GraphSettings::fromConfig($config),
            ]));
        });
    }
}
