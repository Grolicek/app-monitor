<?php

declare(strict_types=1);

namespace App\Core\Enums;

enum ProblemActivityType: string
{
    case Opened = 'opened';
    case Worsened = 'worsened';
    case Acknowledged = 'acknowledged';
    case Muted = 'muted';
    case Unmuted = 'unmuted';
    case Assigned = 'assigned';
    case Resolved = 'resolved';
    case Reopened = 'reopened';
    case Commented = 'commented';
    case IssueCreated = 'issue_created';
    case IssueFailed = 'issue_failed';
    case IssueUnlinked = 'issue_unlinked';
    case FixRequested = 'fix_requested';
    case Notified = 'notified';
    case NotificationFailed = 'notification_failed';
}
