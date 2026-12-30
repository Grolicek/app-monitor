<?php

declare(strict_types=1);

namespace Monitor\Laravel\Health;

enum HealthStatus: string
{
    case Pass = 'pass';
    case Warn = 'warn';
    case Fail = 'fail';

    public function worse(self $other): self
    {
        $order = [self::Pass, self::Warn, self::Fail];

        return $order[max(array_search($this, $order, true), array_search($other, $order, true))];
    }
}
