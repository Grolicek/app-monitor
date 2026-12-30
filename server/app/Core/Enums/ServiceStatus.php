<?php

declare(strict_types=1);

namespace App\Core\Enums;

enum ServiceStatus: string
{
    case Ok = 'ok';
    case Warning = 'warning';
    case Critical = 'critical';
    case Silent = 'silent';
    case Unknown = 'unknown';
}
