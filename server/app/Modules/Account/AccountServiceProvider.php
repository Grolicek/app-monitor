<?php

declare(strict_types=1);

namespace App\Modules\Account;

use App\Actions\Fortify\ResetUserPassword;
use App\Actions\Fortify\UpdateUserPassword;
use App\Actions\Fortify\UpdateUserProfileInformation;
use App\Models\User;
use App\Modules\Account\Http\ResetLinkResponse;
use App\Modules\Account\Oidc\OidcProvider;
use App\Modules\Account\Oidc\OidcSettings;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Container\Container;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Fortify\Contracts\FailedPasswordResetLinkRequestResponse;
use Laravel\Fortify\Contracts\SuccessfulPasswordResetLinkRequestResponse;
use Laravel\Fortify\Fortify;
use Laravel\Socialite\Contracts\Factory;
use Laravel\Socialite\SocialiteManager;

final class AccountServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(OidcSettings::class, fn (): OidcSettings => OidcSettings::fromConfig());
        $this->app->bind(FailedPasswordResetLinkRequestResponse::class, ResetLinkResponse::class);
        $this->app->bind(SuccessfulPasswordResetLinkRequestResponse::class, ResetLinkResponse::class);
    }

    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__.'/routes.php');
        $this->configureFortify();
        $this->configureLimits();

        $this->callAfterResolving(Factory::class, function (SocialiteManager $socialite): void {
            $socialite->extend('oidc', fn (Container $app): OidcProvider => $app->make(OidcProvider::class, [
                'request' => $app->make('request'),
                'redirectUrl' => route('oidc.callback'),
            ]));
        });
    }

    private function configureFortify(): void
    {
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        Fortify::updateUserPasswordsUsing(UpdateUserPassword::class);
        Fortify::updateUserProfileInformationUsing(UpdateUserProfileInformation::class);

        ResetPassword::createUrlUsing(
            fn (User $user, string $token): string => url('/reset-password/'.$token).'?'.http_build_query(['email' => $user->email]),
        );
    }

    private function configureLimits(): void
    {
        RateLimiter::for('login', function (Request $request): array {
            $email = mb_strtolower((string) $request->string('email'));

            return [
                Limit::perMinute(5)->by('login:'.hash('sha256', $email).'|'.$request->ip()),
                Limit::perMinute(30)->by('login:'.$request->ip()),
            ];
        });

        RateLimiter::for('two-factor', fn (Request $request): Limit => Limit::perMinute(5)
            ->by('two-factor:'.($request->session()->get('login.id') ?? $request->ip())));

        RateLimiter::for('account', fn (Request $request): Limit => Limit::perMinute(60)
            ->by('account:'.($request->user()->id ?? $request->ip())));

        RateLimiter::for('invitations', fn (Request $request): Limit => Limit::perHour(60)
            ->by('invitations:'.($request->user()->id ?? $request->ip())));

        RateLimiter::for('setup', fn (Request $request): Limit => Limit::perMinute(20)->by('setup:'.$request->ip()));
    }
}
