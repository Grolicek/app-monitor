<?php

declare(strict_types=1);

namespace App\Modules\Setup\Suggestions;

interface RootEntryReader
{
    public function read(string $host): ?RootEntry;
}
