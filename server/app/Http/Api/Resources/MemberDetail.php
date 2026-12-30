<?php

declare(strict_types=1);

namespace App\Http\Api\Resources;

use App\Core\Enums\AccountSource;
use App\Http\Api\Support\Access;
use App\Http\Api\Support\Format;
use App\Models\Membership;
use App\Models\User;
use App\Modules\Account\Sessions\AccountSessions;
use App\Modules\Account\Support\AccountRights;
use App\Modules\System\Administrators;

/** Everything an owner reads about one person. */
final readonly class MemberDetail
{
    public function __construct(private AccountRights $rights, private AccountSessions $sessions, private Administrators $administrators) {}

    /** @return array<string, mixed> */
    public function of(Membership $membership, Access $access, User $reader, ?string $currentSessionId): array
    {
        $user = $membership->user;
        $mayManage = $this->rights->mayManage($reader, $membership);
        $isLastLocalAdministrator = $user->is_administrator && $this->administrators->isLastLocal($user);
        $mayReadSessions = $mayManage || $user->is($reader);

        return [
            ...AccountResource::membership($membership, $access),
            'account' => [
                'username' => $user->username,
                'locale' => $user->locale,
                'isEmailConfirmed' => $user->email_verified_at !== null,
                'createdAt' => Format::time($user->created_at),
                'directorySyncedAt' => Format::time($user->directory_synced_at),
                'isSsoLinked' => $user->oidc_subject !== null,
                'workspaces' => $reader->is_administrator ? $user->workspaces()->orderBy('name')->pluck('name')->all() : null,
            ],
            'sessions' => $mayReadSessions ? $this->sessions->list($user, $currentSessionId) : [],
            'can' => [
                'manageAccount' => $mayManage,
                'changeSource' => ! $isLastLocalAdministrator && $this->rights->mayChangeSource($reader, $membership),
                'setAdministrator' => $this->rights->mayChangeAdministrator($reader, $user),
                'remove' => $this->rights->mayRemove($membership),
            ],
            'isLastLocalAdministrator' => $isLastLocalAdministrator,
            'sources' => array_map(fn (AccountSource $source): string => $source->value, $this->rights->sources($user)),
        ];
    }
}
