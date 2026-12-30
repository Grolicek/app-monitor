<?php

declare(strict_types=1);

namespace App\Modules\Updates\Enums;

enum RunTrigger: string
{
    case Person = 'person';
    case Automatic = 'automatic';
}
