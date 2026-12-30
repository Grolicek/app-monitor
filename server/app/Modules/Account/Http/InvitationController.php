<?php

declare(strict_types=1);

namespace App\Modules\Account\Http;

use App\Actions\Fortify\PasswordRules;
use App\Core\Languages;
use App\Models\Membership;
use App\Models\User;
use App\Modules\Account\Actions\AccountLinks;
use App\Modules\Account\Support\PasswordPolicy;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class InvitationController
{
    public function show(Request $request, string $membership): JsonResponse
    {
        $invitation = $this->openInvitation($membership);

        return new JsonResponse(['data' => [
            'workspaceName' => $invitation->workspace->name,
            'name' => $invitation->user->name,
            'email' => $invitation->user->email,
            'source' => $invitation->user->source->value,
            'hasAccount' => ! $invitation->user->isPending(),
            'expiresAt' => CarbonImmutable::createFromTimestampUTC($request->integer('expires'))->toIso8601ZuluString(),
        ]]);
    }

    /**
     * The link alone opens a new account only. A person with an account accepts while signed in to it.
     */
    public function accept(Request $request, string $membership): JsonResponse
    {
        $invitation = $this->openInvitation($membership);

        if ($invitation->user->isPending()) {
            $this->createAccount($request, $invitation);
        } else {
            abort_if($request->user() === null, 401);
            abort_unless($invitation->user->is($request->user()), 403);
            $this->join($request, $invitation, $invitation->user);
        }

        return new JsonResponse(null, 204);
    }

    private function createAccount(Request $request, Membership $invitation): void
    {
        abort_unless($invitation->user->hasLocalPassword(), 403);

        if (! PasswordPolicy::isOpenToEverybody()) {
            throw ValidationException::withMessages(['password' => __('Passwords of this server are turned off. Choose a different way to sign in.')]);
        }

        $input = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'password' => PasswordRules::forNewPassword(),
        ], attributes: ['name' => __('fields.name.self')]);

        $user = DB::transaction(function () use ($request, $invitation, $input): User {
            $user = User::query()->whereKey($invitation->user_id)->whereNotNull('invited_at')->lockForUpdate()->first();
            abort_if($user === null, 410);
            $user->forceFill([...$input, 'locale' => Languages::bestFor($request->getLanguages()), 'invited_at' => null]);
            $this->join($request, $invitation, $user);

            return $user;
        });

        Auth::guard('web')->login($user);
        $request->session()->regenerate();
    }

    private function join(Request $request, Membership $invitation, User $user): void
    {
        $provesAddress = hash_equals(AccountLinks::markOf($user, $user->email), (string) $request->query('mailed'));

        if ($provesAddress && $user->email_verified_at === null) {
            $user->forceFill(['email_verified_at' => now()]);
        }

        $user->save();
        $invitation->update(['invited_at' => null]);
    }

    private function openInvitation(string $membershipId): Membership
    {
        $membership = Membership::query()->with(['user', 'workspace'])->find((int) $membershipId);
        abort_if($membership === null || $membership->isBlocked() || ! $membership->isPending(), 410);

        return $membership;
    }
}
