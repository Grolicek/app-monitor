<?php

declare(strict_types=1);

namespace App\Modules\Updates\Enums;

enum RunStep: string
{
    case Download = 'download';
    case Backup = 'backup';
    case Prepare = 'prepare';
    case Switch = 'switch';
    case Verify = 'verify';

    public function isBefore(?self $other): bool
    {
        return $other !== null
            && array_search($this, self::cases(), true) < array_search($other, self::cases(), true);
    }
}
