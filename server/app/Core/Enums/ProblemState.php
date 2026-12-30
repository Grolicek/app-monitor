<?php

declare(strict_types=1);

namespace App\Core\Enums;

enum ProblemState: string
{
    case Open = 'open';
    case Acknowledged = 'acknowledged';
    case Muted = 'muted';
    case Resolved = 'resolved';

    /**
     * The states that count as unresolved. A muted problem goes on, but nobody wants to hear about it.
     *
     * @return list<self>
     */
    public static function unresolved(): array
    {
        return [self::Open, self::Acknowledged];
    }
}
