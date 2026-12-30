<?php

declare(strict_types=1);

namespace Monitor\Laravel\Support;

use DateTimeImmutable;
use DateTimeZone;

final class Moment
{
    public static function now(): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d\TH:i:s.u\Z');
    }
}
