<?php

declare(strict_types=1);

namespace App\Modules\Ingest\Recording;

use App\Core\Enums\ServiceStatus;

final class ReportedStatus
{
    /**
     * Read a status of a health report or a heartbeat, or null when the word is unknown.
     */
    public static function from(?string $status): ?ServiceStatus
    {
        return match (strtolower($status ?? '')) {
            'pass', 'ok', 'up', 'healthy' => ServiceStatus::Ok,
            'warn', 'warning', 'degraded' => ServiceStatus::Warning,
            'fail', 'error', 'down', 'critical', 'unhealthy' => ServiceStatus::Critical,
            default => null,
        };
    }
}
