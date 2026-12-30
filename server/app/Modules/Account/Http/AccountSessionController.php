<?php

declare(strict_types=1);

namespace App\Modules\Account\Http;

use App\Http\Api\Support\Answer;
use App\Models\User;
use App\Modules\Account\Sessions\AccountSessions;
use Illuminate\Auth\SessionGuard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

final readonly class AccountSessionController
{
    public function __construct(private AccountSessions $sessions) {}

    public function index(Request $request): JsonResponse
    {
        return Answer::list($this->sessions->list($request->user(), $request->session()->getId()));
    }

    public function destroy(Request $request, string $session): JsonResponse
    {
        if ($this->sessions->isSame($session, $request->session()->getId())) {
            $this->guard()->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return Answer::none();
        }

        abort_unless($this->sessions->end($request->user(), $session), 404);
        $this->rememberThisDevice($request);

        return Answer::none();
    }

    public function destroyOthers(Request $request): JsonResponse
    {
        $this->sessions->endAll($request->user(), exceptId: $request->session()->getId());
        $this->rememberThisDevice($request);

        return Answer::none();
    }

    /**
     * The token of remembered devices was replaced, so the present device receives the new one.
     */
    private function rememberThisDevice(Request $request): void
    {
        /** @var User $user */
        $user = $request->user();

        if ($request->cookies->has($this->guard()->getRecallerName())) {
            $this->guard()->login($user, remember: true);
        }
    }

    private function guard(): SessionGuard
    {
        /** @var SessionGuard $guard */
        $guard = Auth::guard('web');

        return $guard;
    }
}
