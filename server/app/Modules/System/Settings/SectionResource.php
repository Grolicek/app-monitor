<?php

declare(strict_types=1);

namespace App\Modules\System\Settings;

use App\Core\Contracts\SystemSection;
use App\Core\ModuleRegistry;
use App\Http\Api\Resources\AccountResource;
use App\Http\Api\Support\Format;
use App\Http\Api\Support\ModuleForms;
use App\Models\SystemSetting;

final readonly class SectionResource
{
    public function __construct(
        private SystemSettings $settings,
        private ModuleRegistry $registry,
        private ModuleForms $forms,
    ) {}

    /** @return list<array<string, mixed>> */
    public function all(): array
    {
        $saved = SystemSetting::query()->select(['section', 'updated_by', 'updated_at'])->with('editor')->get()->keyBy('section');

        return array_map(fn (string $section): array => [
            'section' => $section,
            'isChanged' => $saved->has($section),
            ...$this->lastChange($saved->get($section)),
        ], array_keys($this->registry->all(SystemSection::class)));
    }

    /** @return array<string, mixed> */
    public function one(string $section): array
    {
        $values = $this->settings->values($section);
        $saved = $this->settings->savedValues($section);
        $fields = $this->forms->fields($this->registry->all(SystemSection::class)[$section]);
        $shown = [];
        $secrets = [];
        $origins = [];

        foreach ($fields as $field) {
            $name = $field['name'];
            $isSecret = $field['type'] === 'secret';
            $value = $values[$name] ?? null;
            $shown[$name] = $isSecret ? null : $value;
            $origins[$name] = $this->origin($field, $value, array_key_exists($name, $saved));

            if ($isSecret) {
                $secrets[$name] = filled($value);
            }
        }

        return [
            'section' => $section,
            'values' => $shown,
            'secrets' => (object) $secrets,
            'origins' => $origins,
            'fields' => $fields,
            ...$this->lastChange(SystemSetting::query()->select(['section', 'updated_by', 'updated_at'])->with('editor')->find($section)),
        ];
    }

    /** @param  array<string, mixed>  $field */
    private function origin(array $field, mixed $value, bool $isSaved): string
    {
        $isDefault = blank($value) || $value === ($field['default'] ?? null);

        return match (true) {
            $isSaved => 'interface',
            $isDefault => 'default',
            default => 'server',
        };
    }

    /** @return array{updatedAt: string|null, updatedBy: array{id: int, name: string}|null} */
    private function lastChange(?SystemSetting $setting): array
    {
        return [
            'updatedAt' => Format::time($setting?->updated_at),
            'updatedBy' => AccountResource::person($setting?->editor),
        ];
    }
}
