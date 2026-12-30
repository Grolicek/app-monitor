<?php

declare(strict_types=1);

namespace App\Modules\Setup\Steps;

use App\Core\Enums\ServiceStatus;
use App\Modules\System\Settings\SettingsEditor;
use App\Modules\System\Settings\SystemSettings;

final readonly class SignInStep implements SetupStep
{
    private const array SECTIONS = ['directory', 'sso'];

    public function __construct(private SystemSettings $settings, private SettingsEditor $editor) {}

    public static function key(): string
    {
        return 'sign-in';
    }

    public static function isRequired(): bool
    {
        return false;
    }

    public function isDone(): bool
    {
        return array_any(self::SECTIONS, fn (string $section): bool => $this->settings->savedValues($section) !== [] || $this->isEnabled($section));
    }

    public function check(): StepCheck
    {
        $enabled = array_filter(self::SECTIONS, $this->isEnabled(...));
        $last = new StepCheck(ServiceStatus::Ok, __('People sign in with a password of this server.'));

        foreach ($enabled as $section) {
            $last = StepCheck::of($this->editor->test($section, $this->settings->values($section), []));

            if ($last->status !== ServiceStatus::Ok) {
                return $last;
            }
        }

        return $last;
    }

    private function isEnabled(string $section): bool
    {
        return $this->settings->values($section)['isEnabled'] === true;
    }
}
