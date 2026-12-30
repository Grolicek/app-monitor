<?php

declare(strict_types=1);

namespace App\Modules\Issues\Trackers;

use App\Modules\Issues\IssueException;

final class IssueNumber
{
    public static function from(mixed $value): string
    {
        if (! is_int($value) && ! (is_string($value) && ctype_digit($value))) {
            throw new IssueException(__('The tracker answered without the number of the issue.'));
        }

        return (string) $value;
    }
}
