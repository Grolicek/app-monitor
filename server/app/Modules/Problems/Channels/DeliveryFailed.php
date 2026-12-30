<?php

declare(strict_types=1);

namespace App\Modules\Problems\Channels;

use RuntimeException;

/** Its message is shown to people and therefore holds no address and no secret. */
final class DeliveryFailed extends RuntimeException
{
    public static function forStatus(int $status): self
    {
        return new self(__('The receiver answered with status :status.', ['status' => $status]));
    }

    public static function unreachable(): self
    {
        return new self(__('The receiver did not answer in time.'));
    }
}
