<?php

declare(strict_types=1);

namespace App\Modules\System\Settings;

use App\Core\Contracts\SystemSection;
use App\Core\Contracts\TestsSettings;
use App\Core\Data\TestOutcome;
use App\Core\ModuleRegistry;
use App\Http\Api\Support\ModuleConfig;
use App\Http\Api\Support\ModuleForms;
use App\Models\SystemSetting;
use App\Models\User;
use App\Modules\System\Audit\AuditLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Lang;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

final readonly class SettingsEditor
{
    public function __construct(
        private SystemSettings $settings,
        private ModuleRegistry $registry,
        private ModuleConfig $modules,
        private ModuleForms $forms,
    ) {}

    /** @return list<string> */
    public function sections(): array
    {
        return array_keys($this->registry->all(SystemSection::class));
    }

    /**
     * @param  array<string, mixed>  $input
     *
     * @throws ValidationException
     */
    public function save(string $section, #[SensitiveParameter] array $input, ?User $editor): void
    {
        $before = $this->settings->values($section);
        $values = $this->validated($section, $input);
        $saved = $this->settings->savedValues($section);

        foreach ($this->secrets($section) as $secret) {
            if (blank($input[$secret] ?? null)) {
                unset($values[$secret]);

                if (isset($saved[$secret])) {
                    $values[$secret] = $saved[$secret];
                }
            }
        }

        DB::transaction(function () use ($section, $values, $before, $editor): void {
            $setting = SystemSetting::query()->updateOrCreate(['section' => $section], ['values' => $values, 'updated_by' => $editor?->id]);
            $this->record('settings.updated', $setting, $before, [...$this->settings->serverValues($section), ...$values]);
        });
        $this->settings->refresh();
    }

    /**
     * Return to the configuration of the server. Works for values that cannot be read as well.
     */
    public function reset(string $section): bool
    {
        $before = $this->settings->values($section);

        $isReset = DB::transaction(function () use ($section, $before): bool {
            $setting = SystemSetting::query()->find($section);

            if ($setting === null) {
                return false;
            }

            $setting->delete();
            $this->record('settings.reset', $setting, $before, $this->settings->serverValues($section));

            return true;
        });
        $this->settings->refresh();

        return $isReset;
    }

    public function canTest(string $section): bool
    {
        return is_subclass_of($this->registry->all(SystemSection::class)[$section], TestsSettings::class);
    }

    /**
     * @param  array<string, mixed>  $values
     * @param  array<string, mixed>  $input
     */
    public function test(string $section, #[SensitiveParameter] array $values, array $input): TestOutcome
    {
        try {
            $validated = $this->validated($section, $values);
        } catch (ValidationException $exception) {
            return $this->invalid($section, $exception);
        }

        return $this->settings->using($section, $validated, function () use ($section, $input): TestOutcome {
            $module = $this->registry->get(SystemSection::class, $section);

            return $module instanceof TestsSettings ? $module->test($input) : TestOutcome::failed(__('This section has no test.'));
        });
    }

    /** @return list<string> */
    public function secrets(string $section): array
    {
        return $this->forms->namesOfType($this->registry->all(SystemSection::class)[$section], 'secret');
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function validated(string $section, #[SensitiveParameter] array $input): array
    {
        $values = $this->modules->validateValues(SystemSection::class, $section, $input, $this->settings->values($section), $this->labels($section));

        return $this->settings->typed($section, $values);
    }

    /**
     * An entry of a list carries the name of its list. A section of an extension may come without names.
     *
     * @return array<string, string>
     */
    private function labels(string $section): array
    {
        $names = Lang::get("fields.system.{$section}");
        $labels = [];

        foreach (array_keys($this->registry->all(SystemSection::class)[$section]::rules()) as $field) {
            $labels[$field] = is_array($names) ? $names[explode('.', $field)[0]] ?? $field : $field;
        }

        return $labels;
    }

    private function invalid(string $section, ValidationException $exception): TestOutcome
    {
        $labels = $this->labels($section);
        $details = [];

        foreach ($exception->errors() as $field => $messages) {
            $details[] = ['label' => $labels[explode('.', $field)[0]] ?? $field, 'value' => $messages[0]];
        }

        return TestOutcome::failed(__('Correct the form first.'), $details);
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    private function record(string $action, SystemSetting $setting, array $before, array $after): void
    {
        $secrets = $this->secrets($setting->section);
        $changes = [];

        foreach (array_keys([...$before, ...$after]) as $field) {
            $pair = [$before[$field] ?? null, $after[$field] ?? null];

            if ($pair[0] !== $pair[1]) {
                $changes[$field] = in_array($field, $secrets, true) ? [null, null] : $pair;
            }
        }

        AuditLog::record($action, $setting, $changes);
    }
}
