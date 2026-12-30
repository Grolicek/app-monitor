<?php

declare(strict_types=1);

namespace App\Core\Enums;

enum ProblemState: string
{
    case Open = 'open';
    case Acknowledged = 'acknowledged';
    case Muted = 'muted';
    case Resolved = 'resolved';
}
