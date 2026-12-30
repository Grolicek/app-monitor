<?php

declare(strict_types=1);

namespace App\Modules\Ingest\Recording;

/**
 * How many records of one kind an environment can create by reporting new names.
 */
enum Ceiling: int
{
    case Services = 200;
    case Queues = 300;
    case Tasks = 500;
    case ReleasesPerHour = 20;
}
