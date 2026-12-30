<?php

declare(strict_types=1);

namespace App\Modules\Setup\Suggestions;

interface SuggestsValues
{
    /** @return list<Suggestion> */
    public function suggest(Asker $asker): array;
}
