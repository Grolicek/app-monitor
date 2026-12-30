<?php

declare(strict_types=1);

namespace App\Http\Api\Controllers;

use App\Core\Enums\AccountSource;
use App\Core\Enums\MemberRole;
use App\Http\Api\Resources\AccountResource;
use App\Http\Api\Support\Access;
use App\Http\Api\Support\Answer;
use App\Http\Api\Support\NotificationRules;
use App\Models\Membership;
use App\Models\Workspace;
use App\Modules\Account\Actions\MemberManager;
use App\Modules\Account\Support\AccountRights;
use App\Modules\Account\Support\MemberChange;
use App\Modules\System\Audit\AuditLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final readonly class MemberController
{
    public function __construct(private MemberManager $members, private AccountRights $rights) {}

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
        $isFromDirectory = $request->input('source') === AccountSource::Directory->value;
        $input = $request->validate([
            'source' => ['sometimes', Rule::enum(AccountSource::class)],
            'username' => ['nullable', Rule::requiredIf($isFromDirectory), 'string', 'max:255'],
            'name' => [Rule::excludeIf($isFromDirectory), 'required', 'string', 'max:255'],
            'email' => [Rule::excludeIf($isFromDirectory), 'required', 'string', 'email', 'max:255'],
            'role' => ['required', Rule::enum(MemberRole::class)],
            ...$this->accessRules(),
        ], attributes: ['name' => __('fields.name.member'), 'username' => __('User name')]);
        $source = AccountSource::from($input['source'] ?? AccountSource::Local->value);
        $this->ensureOpen($source);

        if ($isFromDirectory) {
            $membership = $this->members->addFromDirectory($workspace, $input['username'], $this->change($input));
            AuditLog::record('member.added', $membership, ['role' => [null, $membership->role]], $workspace);

            return Answer::record([...AccountResource::membership($membership, $access), 'inviteUrl' => null, 'isMailed' => false], 201);
        }

        $invitation = $this->members->invite($workspace, $request->user(), $input['name'], $input['email'], $this->change($input), $source);
        AuditLog::record('member.invited', $invitation['membership'], ['role' => [null, $invitation['membership']->role]], $workspace);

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
        $before = $this->auditedValues($membership);
        $this->members->change($membership, $this->change($input));
        $this->recordChange($workspace, $membership, $before);

        return Answer::record(AccountResource::membership($membership, $access));
    }

    public function destroy(Workspace $workspace, Membership $membership): JsonResponse
    {
        DB::transaction(function () use ($workspace, $membership): void {
            AuditLog::record('member.removed', $membership, ['role' => [$membership->role, null]], $workspace);
            $this->members->remove($membership);
        });

        return Answer::none();
    }

    private function ensureOpen(AccountSource $source): void
    {
        if (! $this->rights->isOpen($source)) {
            throw ValidationException::withMessages(['source' => __('This way of signing in is not set up on the server.')]);
        }
    }

    /** @return array<string, mixed> */
    private function auditedValues(Membership $membership): array
    {
        return [
            'role' => $membership->role->value,
            'projectIds' => $membership->visibleProjectIds(),
            'isBlocked' => $membership->isBlocked(),
            'notifications' => $membership->is_notified ? $membership->notified_severity->value : null,
        ];
    }

    /** @param  array<string, mixed>  $before */
    private function recordChange(Workspace $workspace, Membership $membership, array $before): void
    {
        $changes = [];

        foreach ($this->auditedValues($membership) as $field => $value) {
            if ($before[$field] !== $value) {
                $changes[$field] = [$before[$field], $value];
            }
        }

        if (array_keys($changes) === ['isBlocked']) {
            AuditLog::record($membership->isBlocked() ? 'member.blocked' : 'member.unblocked', $membership, [], $workspace);
        } elseif ($changes !== []) {
            AuditLog::record('member.changed', $membership, $changes, $workspace);
        }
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
