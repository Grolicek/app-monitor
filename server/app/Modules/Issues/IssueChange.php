<?php

declare(strict_types=1);

namespace App\Modules\Issues;

enum IssueChange: string
{
    case Seen = 'seen';
    case Reopened = 'reopened';
    case Resolved = 'resolved';
}
