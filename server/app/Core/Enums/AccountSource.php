<?php

declare(strict_types=1);

namespace App\Core\Enums;

/** Where an account comes from, which decides how its person signs in. */
enum AccountSource: string
{
    case Local = 'local';
    case Directory = 'directory';
    case Sso = 'sso';
}
