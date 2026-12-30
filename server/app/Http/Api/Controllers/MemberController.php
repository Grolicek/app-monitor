<?php

declare(strict_types=1);

namespace App\Http\Api\Controllers;

use App\Core\Enums\MemberRole;
use App\Http\Api\Resources\AccountResource;
use App\Http\Api\Support\Access;
use App\Http\Api\Support\Answer;
use App\Http\Api\Support\NotificationRules;
use App\Models\Membership;
use App\Models\Workspace;
use App\Modules\Account\Actions\MemberManager;
use App\Modules\Account\Support\MemberChange;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final readonly class MemberController
{
    public function __construct(private MemberManager $members) {}

    /**
     * A blocked person cannot take a problem, so only owners meet them in the list.
     */
    public function index(Workspace $workspace, Access $access): JsonResponse
    {
        $memberships = $workspace->memberships()
            ->with(['user', 'projects:id', 'notificationProjects:id'])
            ->unless($access->role->canManage(), fn (Builder $query) => $query->whereNull('blocked_at'))
            ->get()
            ->sortBy(fn (Membership $membership): string => mb_strtolower($membership->user->name));

        return Answer::list($memberships->map(fn (Membership $membership): array => AccountResource::membership($membership, $access)));
    }

    public function store(Request $request, Workspace $workspace, Access $access): JsonResponse
    {
        $input = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'role' => ['required', Rule::enum(MemberRole::class)],
            ...$this->accessRules(),
        ], attributes: ['name' => __('fields.name.member')]);
        $invitation = $this->members->invite($workspace, $request->user(), $input['name'], $input['email'], $this->change($input));

        return Answer::record([
            ...AccountResource::membership($invitation['membership'], $access),
            'inviteUrl' => $invitation['inviteUrl'],
            'isMailed' => $invitation['isMailed'],
        ], 201);
    }

    public function update(Request $request, Workspace $workspace, Membership $membership, Access $access): JsonResponse
    {
        $input = $request->validate([
            'role' => ['sometimes', Rule::enum(MemberRole::class)],
            'isBlocked' => ['sometimes', 'boolean'],
            ...$this->accessRules(),
        ]);
        $this->members->change($membership, $this->change($input));

        return Answer::record(AccountResource::membership($membership, $access));
    }

    public function destroy(Workspace $workspace, Membership $membership): JsonResponse
    {
        $this->members->remove($membership);

        return Answer::none();
    }

    /** @return array<string, list<mixed>> */
    private function accessRules(): array
    {
        return [
            ...NotificationRules::projectList('projectIds'),
            'notifications' => ['sometimes', 'array:isEnabled,minimumSeverity,projectIds'],
            ...NotificationRules::under('notifications.'),
        ];
    }

    /** @param  array<string, mixed>  $input */
    private function change(array $input): MemberChange
    {
        return new MemberChange(
            role: isset($input['role']) ? MemberRole::from($input['role']) : null,
            changesProjects: array_key_exists('projectIds', $input),
            projectIds: NotificationRules::ids($input['projectIds'] ?? null),
            isBlocked: isset($input['isBlocked']) ? (bool) $input['isBlocked'] : null,
            notifications: isset($input['notifications']) ? NotificationRules::typed($input['notifications']) : null,
        );
    }
}
