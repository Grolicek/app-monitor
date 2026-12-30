<?php

declare(strict_types=1);

namespace App\Modules\Setup\Steps;

use App\Core\Enums\ServiceStatus;
use App\Modules\Mail\MailConnection;
use App\Modules\System\Settings\SystemSettings;

final readonly class MailStep implements SetupStep
{
    public function __construct(private SystemSettings $settings, private MailConnection $connection) {}

    public static function key(): string
    {
        return 'mail';
    }

    public static function isRequired(): bool
    {
        return false;
    }

    public function isDone(): bool
    {
        return $this->settings->savedValues('mail') !== [] || $this->isOn();
    }

    public function check(): StepCheck
    {
        if (! $this->isOn()) {
            return new StepCheck(ServiceStatus::Warning, __('Mail is off, so nobody hears about a problem by email.'));
        }

        $failure = $this->connection->failure();

        return $failure === null
            ? new StepCheck(ServiceStatus::Ok, __('The mail server accepts this server.'))
            : new StepCheck(ServiceStatus::Critical, $failure);
    }

    private function isOn(): bool
    {
        return $this->settings->values('mail')['driver'] !== 'none';
    }
}
