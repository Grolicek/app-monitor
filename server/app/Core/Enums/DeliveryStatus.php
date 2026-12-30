<?php

declare(strict_types=1);

namespace App\Core\Enums;

enum DeliveryStatus: string
{
    case Pending = 'pending';
    case Sending = 'sending';
    case Delivered = 'delivered';
    case Skipped = 'skipped';
    case Failed = 'failed';

    public function isFinished(): bool
    {
        return in_array($this, [self::Delivered, self::Skipped, self::Failed], true);
    }
}
