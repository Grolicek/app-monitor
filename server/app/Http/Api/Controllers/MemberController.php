<?php

declare(strict_types=1);

namespace App\Http\Api\Controllers;

use App\Core\Enums\MemberRole;
use App\Http\Api\Resources\AccountResource;
use App\Http\Api\Support\Answer;
use App\Models\Membership;
use App\Models\Workspace;
use App\Modules\Account\Actions\MemberManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final readonly class MemberController
{
    public function __construct(private MemberManager $members) {}

    public function index(Workspace $workspace): JsonResponse
    {
        $memberships = $workspace->memberships()->with('user')->get()
            ->sortBy(fn (Membership $membership): string => mb_strtolower($membership->user->name));

        return Answer::list($memberships->map(AccountResource::membership(...)));
    }

    public function store(Request $request, Workspace $workspace): JsonResponse
    {
        $input = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'role' => ['required', Rule::enum(MemberRole::class)],
        ], attributes: ['name' => __('fields.name.member')]);
        $invitation = $this->members->invite(
            $workspace,
            $request->user(),
            $input['name'],
            $input['email'],
            MemberRole::from($input['role']),
        );

        return Answer::record([
            ...AccountResource::membership($invitation['membership']),
            'inviteUrl' => $invitation['inviteUrl'],
            'isMailed' => $invitation['isMailed'],
        ], 201);
    }

    public function update(Request $request, Workspace $workspace, Membership $membership): JsonResponse
    {
        $input = $request->validate(['role' => ['required', Rule::enum(MemberRole::class)]]);
        $this->members->changeRole($membership, MemberRole::from($input['role']));

        return Answer::record(AccountResource::membership($membership));
    }

    public function destroy(Workspace $workspace, Membership $membership): JsonResponse
    {
        $this->members->remove($membership);

        return Answer::none();
    }
}
