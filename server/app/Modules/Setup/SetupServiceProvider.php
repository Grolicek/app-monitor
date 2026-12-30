<?php

declare(strict_types=1);

namespace App\Modules\Setup;

use App\Modules\Setup\Console\SetupLinkCommand;
use App\Modules\Setup\Dns\DnsLookup;
use App\Modules\Setup\Dns\QuickDnsLookup;
use App\Modules\Setup\Suggestions\LdapRootEntryReader;
use App\Modules\Setup\Suggestions\MailDomain;
use App\Modules\Setup\Suggestions\RootEntryReader;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

final class SetupServiceProvider extends ServiceProvider
{
    private const array REQUESTS_PER_MINUTE = ['setup-page' => 60, 'setup-code' => 10, 'setup-lookups' => 60, 'address-proof' => 60];

    public function register(): void
    {
        $this->app->bind(DnsLookup::class, fn (): DnsLookup => new QuickDnsLookup);
        $this->app->bind(RootEntryReader::class, LdapRootEntryReader::class);
        $this->app->scoped(MailDomain::class);
    }

    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__.'/routes.php');
        $this->commands([SetupLinkCommand::class]);

        foreach (self::REQUESTS_PER_MINUTE as $name => $attempts) {
            RateLimiter::for($name, fn (Request $request): Limit => Limit::perMinute($attempts)->by("{$name}:{$request->ip()}"));
        }
    }
}
