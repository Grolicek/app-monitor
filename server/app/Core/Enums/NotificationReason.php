<?php

declare(strict_types=1);

namespace App\Core\Enums;

enum NotificationReason: string
{
    case Opened = 'opened';
    case Worsened = 'worsened';
    case Reopened = 'reopened';
    case Reminder = 'reminder';
    case Escalated = 'escalated';
    case Resolved = 'resolved';
    case Digest = 'digest';
    case IssueFlood = 'issue_flood';
    case Test = 'test';
}
