<?php

declare(strict_types=1);

namespace App\Core\Contracts;

/**
 * Optional companion of a module whose form fields cannot be told from its validation rules.
 */
interface DescribesFields
{
    /**
     * Only the fields that need a correction, keyed by the name used in the rules.
     *
     * @return array<string, array{type?: string, required?: bool, options?: list<string>, default?: mixed}>
     */
    public static function fields(): array;
}
