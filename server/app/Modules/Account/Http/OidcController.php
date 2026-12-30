<?php

declare(strict_types=1);

namespace App\Modules\Account\Http;

use App\Modules\Account\Oidc\LinkOidcUser;
use App\Modules\Account\Oidc\OidcException;
use App\Modules\Account\Oidc\OidcProvider;
use App\Modules\Account\Oidc\OidcSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Laravel\Socialite\Contracts\Factory;
use Laravel\Socialite\Two\User as OidcUser;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirect;
use Throwable;

final readonly class OidcController
{
    private const string LOCAL_PATH = '#^/(?!/)[^\s\\\\]*$#D';

    public function __construct(
        private Factory $socialite,
        private OidcSettings $settings,
        private LinkOidcUser $link,
    ) {}

    public function redirect(Request $request): SymfonyRedirect
    {
        abort_unless($this->settings->isEnabled(), 404);

        $next = $request->query('next');

        if (is_string($next) && preg_match(self::LOCAL_PATH, $next) === 1) {
            $request->session()->put('url.intended', $next);
        }

        try {
            return $this->provider($request)->redirect();
        } catch (Throwable $exception) {
            return $this->failed($exception);
        }
    }

    public function callback(Request $request): RedirectResponse
    {
        abort_unless($this->settings->isEnabled(), 404);

        try {
            /** @var OidcUser $identity */
            $identity = $this->provider($request)->user();
            $user = $this->link->handle($identity);
        } catch (Throwable $exception) {
            return $this->failed($exception);
        }

        Auth::guard('web')->login($user);
        $request->session()->regenerate();

        return redirect()->intended('/');
    }

    private function provider(Request $request): OidcProvider
    {
        /** @var OidcProvider $provider */
        $provider = $this->socialite->driver('oidc');

        return $provider->setRequest($request);
    }

    private function failed(Throwable $exception): RedirectResponse
    {
        Log::warning('OpenID Connect sign in failed', [
            'reason' => $exception instanceof OidcException ? $exception->getMessage() : $exception::class,
        ]);

        $code = $exception instanceof OidcException ? $exception->publicCode : OidcException::FAILED;

        return redirect('/login?error='.$code);
    }
}
