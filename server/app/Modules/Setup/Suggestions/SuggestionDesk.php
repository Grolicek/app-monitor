<?php

declare(strict_types=1);

namespace App\Modules\Setup\Suggestions;

use App\Core\Contracts\SystemSection;
use App\Core\ModuleRegistry;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\Validator;

/**
 * Collects the suggestions of a step. A value passes the same rules as one a person types, and otherwise it is dropped.
 */
final readonly class SuggestionDesk
{
    private const array SOURCES = [
        'general' => [GeneralSuggestions::class],
        'sign-in' => [DirectorySuggestions::class, SignOnSuggestions::class],
        'mail' => [MailSuggestions::class],
    ];

    public function __construct(private Container $container, private ModuleRegistry $registry) {}

    /**
     * @return array<string, array<string, array{value: mixed, from: string}>> By section and field.
     */
    public function for(Asker $asker, ?string $step): array
    {
        $sources = $step === null ? array_merge(...array_values(self::SOURCES)) : self::SOURCES[$step] ?? [];
        $values = [];

        foreach ($sources as $source) {
            foreach ($this->container->make($source)->suggest($asker) as $suggestion) {
                if ($this->isAllowed($suggestion)) {
                    $values[$suggestion->section][$suggestion->field] = ['value' => $suggestion->value, 'from' => $suggestion->place->value];
                }
            }
        }

        return $values;
    }

    private function isAllowed(Suggestion $suggestion): bool
    {
        if ($suggestion->value === null || $suggestion->value === [] || $this->hasControlCharacter($suggestion->value)) {
            return false;
        }

        $all = $this->registry->all(SystemSection::class)[$suggestion->section]::rules();
        $rules = array_filter($all, fn (string $field): bool => explode('.', $field)[0] === $suggestion->field, ARRAY_FILTER_USE_KEY);

        return Validator::make([$suggestion->field => $suggestion->value], $rules)->passes();
    }

    private function hasControlCharacter(mixed $value): bool
    {
        return array_any((array) $value, fn (mixed $part): bool => is_string($part) && preg_match('/^[^\p{C}]*$/uD', $part) !== 1);
    }
}
