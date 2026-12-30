<?php

declare(strict_types=1);

namespace App\Modules\Ingest\Storage;

final class GroupHash
{
    public static function of(string $groupKey): string
    {
        return hash('xxh128', $groupKey);
    }
}
