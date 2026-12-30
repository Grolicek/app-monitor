<?php

declare(strict_types=1);

namespace App\Http\Api\Resources;

use App\Core\Enums\AccountSource;
use App\Http\Api\Support\Access;
use App\Http\Api\Support\Format;
use App\Models\Membership;
use App\Models\User;
use App\Modules\Account\Support\TwoFactorPolicy;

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
            'isAdministrator' => $user->is_administrator,
            'source' => $user->source->value,
            'mustEnableTwoFactor' => TwoFactorPolicy::isMissingFor($user),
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

    /**
     * Owners read everything. Others need the list to give a problem to somebody, so the rest reads as empty.
     *
     * @return array<string, mixed>
     */
    public static function membership(Membership $membership, Access $reader): array
    {
        $isOwner = $reader->role->canManage();
        $isOwnRow = $membership->is($reader->membership);

        return [
            'id' => $membership->id,
            'user' => ['id' => $membership->user->id, 'name' => $membership->user->name, 'email' => $membership->user->email],
            'role' => $membership->role->value,
            'source' => $isOwner ? $membership->user->source->value : AccountSource::Local->value,
            'isAdministrator' => $isOwner && $membership->user->is_administrator,
            'isPending' => $membership->isPending(),
            'isBlocked' => $isOwner && $membership->isBlocked(),
            'projectIds' => $isOwner ? $membership->visibleProjectIds() : null,
            'hasTwoFactor' => $isOwner && $membership->user->hasEnabledTwoFactorAuthentication(),
            'lastSeenAt' => $isOwner ? Format::time($membership->last_seen_at) : null,
            'invitedAt' => $isOwner ? Format::time($membership->invited_at) : null,
            'notifications' => self::notifications($isOwner || $isOwnRow ? $membership : new Membership),
        ];
    }

    /** @return array{isEnabled: bool, minimumSeverity: string, projectIds: list<int>|null} */
    public static function notifications(Membership $membership): array
    {
        return [
            'isEnabled' => $membership->is_notified && $membership->hasNotifiedProjects(),
            'minimumSeverity' => $membership->notified_severity->value,
            'projectIds' => $membership->notifiedProjectIds(),
        ];
    }
}
