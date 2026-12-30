<?php

declare(strict_types=1);

namespace App\Modules\Setup\Suggestions;

final readonly class Suggestion
{
    public function __construct(public string $section, public string $field, public mixed $value, public Place $place) {}
}
