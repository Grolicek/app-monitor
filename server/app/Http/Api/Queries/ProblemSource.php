<?php

declare(strict_types=1);

namespace App\Http\Api\Queries;

use App\Core\Enums\EventType;
use App\Core\Enums\ProblemKind;
use App\Models\Problem;

/**
 * The events and metrics behind a problem. The group hash stands at the end of the fingerprint of such a problem.
 */
final readonly class ProblemSource
{
    private function __construct(public EventType $type, public string $groupHash, public bool $countsFailures) {}

    public static function of(Problem $problem): ?self
    {
        if ($problem->kind === ProblemKind::ServerErrors) {
            return new self(EventType::Request, '', true);
        }

        $type = match ($problem->kind) {
            ProblemKind::Exception => EventType::Exception,
            ProblemKind::FailedJob => EventType::JobAttempt,
            ProblemKind::ScheduledTask => EventType::ScheduledTask,
            ProblemKind::SlowRoute => EventType::Request,
            default => null,
        };

        if ($type === null || preg_match('/(?:^|:)([0-9a-f]{32})$/', $problem->fingerprint, $match) !== 1) {
            return null;
        }

        return new self($type, $match[1], in_array($type, [EventType::JobAttempt, EventType::ScheduledTask], true));
    }
}
