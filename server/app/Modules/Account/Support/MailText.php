<?php

declare(strict_types=1);

namespace App\Modules\Account\Support;

use Illuminate\Support\Str;

final class MailText
{
    private const int LONGEST_NAME = 100;

    /**
     * People choose these names, so they may neither format a mail nor place a link in it.
     */
    public static function name(string $name): string
    {
        $plain = (string) preg_replace('/[^\p{L}\p{M}\p{N} .,&\'-]+/u', ' ', mb_scrub($name));

        $withoutHostNames = (string) preg_replace('/\.(?=\S)/u', ' ', $plain);

        return Str::limit(Str::squish($withoutHostNames), self::LONGEST_NAME);
    }
}
