<?php

declare(strict_types=1);

namespace App\Modules\Account\Actions;

use App\Models\Workspace;
use Illuminate\Support\Str;

final class WorkspaceSlug
{
    private const array RESERVED = [
        'account', 'api', 'auth', 'build', 'confirm-email', 'export', 'forgot-password', 'healthz', 'invitations', 'login', 'logout',
        'profile', 'readyz', 'reset-password', 'setup', 'status', 'system', 'two-factor-challenge',
        'unreachable', 'up', 'user',
    ];

    public function for(string $name): string
    {
        $base = Str::limit(Str::slug($name), 60, '');

        if ($base === '') {
            $base = 'workspace';
        }

        $slug = $base;
        $number = 2;

        while (in_array($slug, self::RESERVED, true) || Workspace::query()->where('slug', $slug)->exists()) {
            $slug = "{$base}-{$number}";
            $number++;
        }

        return $slug;
    }
}
