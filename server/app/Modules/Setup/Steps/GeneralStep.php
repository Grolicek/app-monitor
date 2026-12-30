<?php

declare(strict_types=1);

namespace App\Modules\Setup\Steps;

use App\Core\Enums\ServiceStatus;
use App\Modules\System\Settings\SettingsEditor;
use App\Modules\System\Settings\SystemSettings;
use Illuminate\Http\Request;

final readonly class GeneralStep implements SetupStep
{
    public function __construct(private SystemSettings $settings, private SettingsEditor $editor, private Request $request) {}

    public static function key(): string
    {
        return 'general';
    }

    public static function isRequired(): bool
    {
        return true;
    }

    public function isDone(): bool
    {
        return $this->settings->savedValues('general') !== [];
    }

    /**
     * An address may work for people and stay out of reach for the server itself, so a failure only warns.
     */
    public function check(): StepCheck
    {
        $outcome = $this->editor->test('general', $this->settings->values('general'), ['origin' => $this->request->getSchemeAndHttpHost()]);

        return new StepCheck($outcome->isOk ? ServiceStatus::Ok : ServiceStatus::Warning, $outcome->message);
    }
}
