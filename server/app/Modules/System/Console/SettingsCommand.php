<?php

declare(strict_types=1);

namespace App\Modules\System\Console;

use App\Modules\System\Settings\SectionResource;
use App\Modules\System\Settings\SettingsEditor;
use Illuminate\Console\Command;

final class SettingsCommand extends Command
{
    protected $signature = 'monitor:settings
        {section : Name of the section, for example mail or directory}
        {--reset : Drop the saved values and return to the ones of the server}';

    protected $description = 'Show one section of the system settings, or return it to the values of the server';

    public function handle(SettingsEditor $editor, SectionResource $resource): int
    {
        $section = (string) $this->argument('section');

        if (! in_array($section, $editor->sections(), true)) {
            $this->components->error("There is no section {$section}. Choose one of ".implode(', ', $editor->sections()).'.');

            return self::FAILURE;
        }

        if ($this->option('reset')) {
            $this->components->info($editor->reset($section)
                ? "The section {$section} uses the values of the server again."
                : "The section {$section} has no saved values.");

            return self::SUCCESS;
        }

        $shown = $resource->one($section);
        $secrets = (array) $shown['secrets'];

        foreach ($shown['values'] as $field => $value) {
            $text = array_key_exists($field, $secrets) ? ($secrets[$field] ? 'is set' : '') : $this->text($value);
            $this->components->twoColumnDetail($field, "{$text} ({$shown['origins'][$field]})");
        }

        return self::SUCCESS;
    }

    private function text(mixed $value): string
    {
        return is_string($value) ? $value : (string) json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
