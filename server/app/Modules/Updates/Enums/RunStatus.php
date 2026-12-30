<?php

declare(strict_types=1);

namespace App\Modules\Updates\Enums;

enum RunStatus: string
{
    case Waiting = 'waiting';
    case Running = 'running';
    case Succeeded = 'succeeded';
    case Returned = 'returned';
    case Failed = 'failed';

    public const array OPEN = [self::Waiting, self::Running];

    public function isOpen(): bool
    {
        return in_array($this, self::OPEN, true);
    }

    public function auditAction(): string
    {
        return match ($this) {
            self::Waiting, self::Running => 'update.requested',
            self::Succeeded => 'update.finished',
            self::Returned => 'update.returned',
            self::Failed => 'update.failed',
        };
    }
}
