<?php

declare(strict_types=1);

namespace App\Modules\System\Sections;

use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Asks for a value only while every named field has its expected value.
 */
final class RequiredWhen implements DataAwareRule, ValidationRule
{
    public bool $implicit = true;

    /** @var array<string, mixed> */
    private array $data = [];

    /** @param  array<string, string|bool|list<string>>  $conditions */
    public function __construct(private readonly array $conditions) {}

    /** @param  array<string, mixed>  $data */
    public function setData(array $data): static
    {
        $this->data = $data;

        return $this;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (blank($value) && $this->applies()) {
            $fail('validation.required')->translate();
        }
    }

    private function applies(): bool
    {
        foreach ($this->conditions as $field => $expected) {
            $actual = $this->data[$field] ?? null;
            $matches = is_bool($expected)
                ? filter_var($actual, FILTER_VALIDATE_BOOL) === $expected
                : in_array($actual, (array) $expected, true);

            if (! $matches) {
                return false;
            }
        }

        return true;
    }
}
