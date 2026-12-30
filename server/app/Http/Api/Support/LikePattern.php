<?php

declare(strict_types=1);

namespace App\Http\Api\Support;

final class LikePattern
{
    public static function contains(string $text): string
    {
        return '%'.addcslashes($text, '\\%_').'%';
    }
}
