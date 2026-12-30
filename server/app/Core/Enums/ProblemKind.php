<?php

declare(strict_types=1);

namespace App\Core\Enums;

enum ProblemKind: string
{
    case Exception = 'exception';
    case FailedJob = 'failed_job';
    case StuckQueue = 'stuck_queue';
    case ScheduledTask = 'scheduled_task';
    case Silence = 'silence';
    case Health = 'health';
    case ServerErrors = 'server_errors';
    case SlowRoute = 'slow_route';
    case Certificate = 'certificate';
    case Check = 'check';

    public function isCodeProblem(): bool
    {
        return in_array($this, [self::Exception, self::FailedJob], true);
    }

    public function isAvailabilityProblem(): bool
    {
        return in_array($this, [self::Silence, self::Health, self::Check], true);
    }
}
