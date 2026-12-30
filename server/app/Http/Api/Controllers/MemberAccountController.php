<?php

declare(strict_types=1);

namespace App\Http\Api\Controllers;

use App\Core\Enums\AccountSource;
use App\Http\Api\Resources\MemberDetail;
use App\Http\Api\Support\Access;
use App\Http\Api\Support\Answer;
use App\Models\Membership;
use App\Models\Workspace;
use App\Modules\Account\Actions\AccountManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final readonly class MemberAccountController
{
    public function __construct(private AccountManager $accounts, private MemberDetail $detail) {}

    public function show(Request $request, Workspace $workspace, Membership $membership, Access $access): JsonResponse
    {
        return Answer::record($this->detail->of($membership, $access, $request->user(), $request->session()->getId()));
    }

    public function update(Request $request, Workspace $workspace, Membership $membership, Access $access): JsonResponse
    {
        $input = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'email' => ['sometimes', 'required', 'string', 'email', 'max:255'],
            'source' => ['sometimes', 'required', Rule::enum(AccountSource::class)],
            'username' => ['nullable', 'string', 'max:255'],
            'isAdministrator' => ['sometimes', 'required', 'boolean'],
        ], attributes: ['name' => __('fields.name.member'), 'username' => __('User name')]);

        if (isset($input['isAdministrator'])) {
            $input['isAdministrator'] = (bool) $input['isAdministrator'];
        }

        $link = $this->accounts->change($membership, $input, $request->user(), $request->session()->getId());

        return Answer::record([
            ...$this->detail->of($membership, $access, $request->user()->refresh(), $request->session()->getId()),
            'resetUrl' => $link['url'],
            'isMailed' => $link['isMailed'],
        ]);
    }

    public function sendPasswordLink(Request $request, Workspace $workspace, Membership $membership): JsonResponse
    {
        return Answer::record($this->accounts->sendPasswordLink($membership, $request->user()));
    }

    public function removeTwoFactor(Request $request, Workspace $workspace, Membership $membership): JsonResponse
    {
        $this->accounts->removeTwoFactor($membership, $request->user());

        return Answer::none();
    }

    public function endSessions(Request $request, Workspace $workspace, Membership $membership): JsonResponse
    {
        $this->accounts->endSessions($membership, $request->user());

        return Answer::none();
    }

    public function endSession(Request $request, Workspace $workspace, Membership $membership, string $session): JsonResponse
    {
        $this->accounts->endSessions($membership, $request->user(), $session);

        return Answer::none();
    }
}
