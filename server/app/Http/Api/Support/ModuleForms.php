<?php

declare(strict_types=1);

namespace App\Http\Api\Support;

use App\Core\Contracts\DescribesFields;
use Illuminate\Validation\Rules\In;

/**
 * Derives the form of a module from its validation rules. A module corrects a field through DescribesFields.
 */
final class ModuleForms
{
    /**
     * @param  class-string  $module
     * @return list<array<string, mixed>>
     */
    public function fields(string $module): array
    {
        $rules = $module::rules();
        $corrections = is_subclass_of($module, DescribesFields::class) ? $module::fields() : [];
        $fields = [];

        foreach ($rules as $name => $fieldRules) {
            if (str_contains($name, '.')) {
                continue;
            }

            $fieldRules = $this->ruleList($fieldRules);
            $options = $this->options($fieldRules);
            $field = [
                'name' => $name,
                'type' => $this->type($name, $fieldRules, $this->ruleList($rules["{$name}.*"] ?? []), $options),
                'required' => in_array('required', $fieldRules, true),
                ...($options === null ? [] : ['options' => $options]),
                ...($corrections[$name] ?? []),
            ];
            $isAddress = $this->isAddress($field);
            unset($field['isAddress']);
            $fields[] = $isAddress ? [...$field, 'isAddress' => true] : $field;
        }

        return $fields;
    }

    /**
     * @param  class-string  $module
     * @return list<string>
     */
    public function namesOfType(string $module, string $type): array
    {
        return array_column(array_filter($this->fields($module), fn (array $field): bool => $field['type'] === $type), 'name');
    }

    /** @param  array<string, mixed>  $field */
    private function isAddress(array $field): bool
    {
        return $field['isAddress']
            ?? ($field['type'] === 'url' || preg_match('/(host|port|server|endpoint)$/i', $field['name']) === 1);
    }

    /** @return list<mixed> */
    private function ruleList(mixed $rules): array
    {
        return is_string($rules) ? explode('|', $rules) : array_values((array) $rules);
    }

    /**
     * @param  list<mixed>  $rules
     * @param  list<mixed>  $itemRules
     * @param  list<string>|null  $options
     */
    private function type(string $name, array $rules, array $itemRules, ?array $options): string
    {
        $isList = in_array('array', $rules, true) || $itemRules !== [];

        return match (true) {
            preg_match('/(secret|password|token|apiKey)$/i', $name) === 1 => 'secret',
            $isList && preg_match('/^project_?ids$|^projects$/i', $name) === 1 => 'project_list',
            $isList && $this->has($itemRules, 'email') => 'email_list',
            $options !== null => 'select',
            $this->has($rules, 'boolean') => 'boolean',
            $this->has($rules, 'integer'), $this->has($rules, 'numeric') => 'number',
            $this->has($rules, 'url') => 'url',
            default => 'text',
        };
    }

    /** @param  list<mixed>  $rules */
    private function has(array $rules, string $name): bool
    {
        foreach ($rules as $rule) {
            if (is_string($rule) && explode(':', $rule, 2)[0] === $name) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<mixed>  $rules
     * @return list<string>|null
     */
    private function options(array $rules): ?array
    {
        foreach ($rules as $rule) {
            $text = $rule instanceof In ? (string) $rule : $rule;

            if (is_string($text) && str_starts_with($text, 'in:')) {
                return array_map(strval(...), str_getcsv(substr($text, 3), escape: '\\'));
            }
        }

        return null;
    }
}
