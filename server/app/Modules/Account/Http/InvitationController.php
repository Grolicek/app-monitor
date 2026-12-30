<?php

declare(strict_types=1);

namespace App\Modules\Account\Http;

use App\Actions\Fortify\PasswordRules;
use App\Models\Membership;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

final class InvitationController
{
    public function show(Request $request, string $membership): JsonResponse
    {
        $invitation = $this->pendingInvitation($membership);

        return new JsonResponse(['data' => [
            'workspaceName' => $invitation->workspace->name,
            'name' => $invitation->user->name,
            'email' => $invitation->user->email,
            'expiresAt' => CarbonImmutable::createFromTimestampUTC($request->integer('expires'))->toIso8601ZuluString(),
        ]]);
    }

    public function accept(Request $request, string $membership): JsonResponse
    {
        $this->pendingInvitation($membership);

        $input = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'password' => PasswordRules::forNewPassword(),
        ], attributes: ['name' => __('fields.name.self')]);

        $user = DB::transaction(function () use ($membership, $input): User {
            $userId = $this->pendingInvitation($membership)->user_id;
            $user = User::query()->whereKey($userId)->whereNotNull('invited_at')->lockForUpdate()->first();
            abort_if($user === null, 410);
            $user->forceFill([...$input, 'invited_at' => null])->save();

            return $user;
        });

        Auth::guard('web')->login($user);
        $request->session()->regenerate();

        return new JsonResponse(null, 204);
    }

    private function pendingInvitation(string $membershipId): Membership
    {
        $membership = Membership::query()->with(['user', 'workspace'])->find((int) $membershipId);
        abort_if($membership === null || ! $membership->user->isPending(), 410);

        return $membership;
    }
}
