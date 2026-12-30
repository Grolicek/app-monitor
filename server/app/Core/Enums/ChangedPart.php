<?php

declare(strict_types=1);

namespace App\Core\Enums;

/**
 * The parts of the interface that a change can touch.
 */
enum ChangedPart: string
{
    case Problems = 'problems';
    case Traffic = 'traffic';
    case Queues = 'queues';
    case Services = 'services';
    case Checks = 'checks';
    case Schedule = 'schedule';
    case Releases = 'releases';
    case Settings = 'settings';
}
