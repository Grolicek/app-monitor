<?php

declare(strict_types=1);

namespace App\Modules\Account;

use App\Actions\Fortify\ResetUserPassword;
use App\Actions\Fortify\UpdateUserPassword;
use App\Actions\Fortify\UpdateUserProfileInformation;
use App\Models\User;
use App\Modules\Account\Actions\PasswordLink;
use App\Modules\Account\Directory\DirectoryConnector;
use App\Modules\Account\Directory\DirectorySettings;
use App\Modules\Account\Directory\LdapConnector;
use App\Modules\Account\Directory\SyncDirectoryCommand;
use App\Modules\Account\Http\ResetLinkResponse;
use App\Modules\Account\Oidc\OidcProvider;
use App\Modules\Account\Oidc\OidcSettings;
use App\Modules\Account\SignIn\ChallengeProof;
use App\Modules\Account\SignIn\SignIn;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Container\Container;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Fortify\Contracts\FailedPasswordResetLinkRequestResponse;
use Laravel\Fortify\Contracts\SuccessfulPasswordResetLinkRequestResponse;
use Laravel\Fortify\Events\TwoFactorAuthenticationChallenged;
use Laravel\Fortify\Events\ValidTwoFactorAuthenticationCodeProvided;
use Laravel\Fortify\Fortify;
use Laravel\Socialite\Contracts\Factory;
use Laravel\Socialite\SocialiteManager;

final class AccountServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(OidcSettings::class, fn (): OidcSettings => OidcSettings::fromConfig());
        $this->app->bind(DirectorySettings::class, fn (): DirectorySettings => DirectorySettings::fromConfig());
        $this->app->bind(DirectoryConnector::class, LdapConnector::class);
        $this->app->bind(FailedPasswordResetLinkRequestResponse::class, ResetLinkResponse::class);
        $this->app->bind(SuccessfulPasswordResetLinkRequestResponse::class, ResetLinkResponse::class);
    }

    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__.'/routes.php');
        $this->configureFortify();
        $this->configureLimits();
        $this->commands([SyncDirectoryCommand::class]);
        Event::listen(TwoFactorAuthenticationChallenged::class, [ChallengeProof::class, 'remember']);
        Event::listen(ValidTwoFactorAuthenticationCodeProvided::class, [ChallengeProof::class, 'check']);

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command(SyncDirectoryCommand::class)
                ->hourlyAt(7)
                ->when(fn (DirectorySettings $settings): bool => $settings->isEnabled && $settings->syncsHourly)
                ->withoutOverlapping(55)
                ->onOneServer();
        });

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

        Fortify::authenticateUsing(fn (Request $request): ?User => app(SignIn::class)->handle($request));
        Fortify::confirmPasswordsUsing(fn (User $user, ?string $password): bool => app(SignIn::class)->confirm($user, $password));

        ResetPassword::createUrlUsing(PasswordLink::address(...));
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

        RateLimiter::for('directory', fn (Request $request): Limit => Limit::perMinute(40)->by('directory:'.($request->user()->id ?? $request->ip())));

        RateLimiter::for('setup', fn (Request $request): Limit => Limit::perMinute(20)->by('setup:'.$request->ip()));
    }
}
