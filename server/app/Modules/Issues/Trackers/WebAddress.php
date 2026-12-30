<?php

declare(strict_types=1);

namespace App\Modules\Issues\Trackers;

use App\Modules\Issues\IssueException;

final class WebAddress
{
    public static function from(mixed $value): string
    {
        if (! is_string($value) || preg_match('#^https?://[^\s"\'<>()]+$#i', $value) !== 1) {
            throw new IssueException(__('The tracker answered without a usable address.'));
        }

        return $value;
    }
}
