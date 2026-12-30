<?php

declare(strict_types=1);

namespace App\Core\Enums;

enum Severity: string
{
    case Warning = 'warning';
    case Critical = 'critical';

    public function isAtLeast(self $other): bool
    {
        return $this === self::Critical || $other === self::Warning;
    }
}
