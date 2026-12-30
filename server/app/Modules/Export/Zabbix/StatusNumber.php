<?php

declare(strict_types=1);

namespace App\Modules\Export\Zabbix;

use App\Core\Enums\ServiceStatus;

final class StatusNumber
{
    public static function of(ServiceStatus $status): int
    {
        return match ($status) {
            ServiceStatus::Ok => 0,
            ServiceStatus::Warning => 1,
            ServiceStatus::Critical => 2,
            ServiceStatus::Silent => 3,
            ServiceStatus::Unknown => 4,
        };
    }
}
