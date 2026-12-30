<?php

declare(strict_types=1);

namespace App\Core\Enums;

enum MemberRole: string
{
    case Owner = 'owner';
    case Member = 'member';
    case Viewer = 'viewer';

    public function canManage(): bool
    {
        return $this === self::Owner;
    }

    public function canAct(): bool
    {
        return $this !== self::Viewer;
    }
}
