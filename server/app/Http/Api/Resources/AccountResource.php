<?php

declare(strict_types=1);

namespace App\Http\Api\Resources;

use App\Models\Membership;
use App\Models\User;

final class AccountResource
{
    /** @return array<string, mixed> */
    public static function user(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'isEmailConfirmed' => $user->email_verified_at !== null,
            'pendingEmail' => $user->pending_email,
            'locale' => $user->locale,
            'twoFactorEnabled' => $user->hasEnabledTwoFactorAuthentication(),
        ];
    }

    /** @return list<array<string, mixed>> */
    public static function workspaces(User $user): array
    {
        return array_values($user->activeMemberships()
            ->with('workspace')
            ->get()
            ->sortBy('workspace.name')
            ->map(fn (Membership $membership): array => [
                'id' => $membership->workspace->id,
                'slug' => $membership->workspace->slug,
                'name' => $membership->workspace->name,
                'role' => $membership->role->value,
            ])
            ->all());
    }

    /** @return array{id: int, name: string}|null */
    public static function person(?User $user): ?array
    {
        return $user === null ? null : ['id' => $user->id, 'name' => $user->name];
    }

    /** @return array<string, mixed> */
    public static function membership(Membership $membership): array
    {
        return [
            'id' => $membership->id,
            'user' => ['id' => $membership->user->id, 'name' => $membership->user->name, 'email' => $membership->user->email],
            'role' => $membership->role->value,
            'isPending' => $membership->isPending(),
        ];
    }
}
