<?php

declare(strict_types=1);

namespace App\Modules\Problems\Notifications;

use App\Core\Data\ProblemMessage;
use App\Core\Enums\NotificationReason;
use App\Core\Enums\Severity;

final class MessageCodec
{
    /**
     * @return array<string, mixed>
     */
    public static function encode(ProblemMessage $message): array
    {
        return get_object_vars($message);
    }

    /**
     * @param  array<string, mixed>  $stored
     */
    public static function decode(array $stored): ProblemMessage
    {
        $severity = $stored['severity'] ?? null;

        return new ProblemMessage(...[
            ...$stored,
            'reason' => NotificationReason::from($stored['reason']),
            'severity' => $severity === null ? null : Severity::from($severity),
        ]);
    }
}
