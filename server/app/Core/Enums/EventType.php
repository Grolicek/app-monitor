<?php

declare(strict_types=1);

namespace App\Core\Enums;

enum EventType: string
{
    case Request = 'request';
    case Exception = 'exception';
    case QueuedJob = 'queued_job';
    case JobAttempt = 'job_attempt';
    case ScheduledTask = 'scheduled_task';
    case Command = 'command';
    case OutgoingRequest = 'outgoing_request';
    case Log = 'log';
    case Custom = 'custom';
}
