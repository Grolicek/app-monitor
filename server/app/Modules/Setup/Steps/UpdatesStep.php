<?php

declare(strict_types=1);

namespace App\Modules\Setup\Steps;

use App\Core\Enums\ServiceStatus;
use App\Modules\System\Settings\SystemSettings;
use App\Modules\Updates\UpdateDesk;

final readonly class UpdatesStep implements SetupStep
{
    public function __construct(private SystemSettings $settings, private UpdateDesk $desk) {}

    public static function key(): string
    {
        return 'updates';
    }

    public static function isRequired(): bool
    {
        return false;
    }

    public function isDone(): bool
    {
        return $this->settings->savedValues('updates') !== [] && $this->desk->status()->seen_at !== null;
    }

    public function check(): StepCheck
    {
        if (! $this->desk->isConnected($this->desk->status())) {
            return new StepCheck(ServiceStatus::Warning, __('The updater on the host does not report.'));
        }

        return new StepCheck(ServiceStatus::Ok, $this->settings->values('updates')['isAutomatic'] === true
            ? __('The updater reports and installs new versions by itself.')
            : __('The updater reports. A person starts each update.'));
    }
}
