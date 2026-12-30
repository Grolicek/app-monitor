<?php

declare(strict_types=1);

namespace App\Modules\Live;

use App\Core\Events\EnvironmentChanged;
use App\Modules\Live\Http\LiveTicketController;
use Illuminate\Auth\Events\Logout;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

final class LiveServiceProvider extends ServiceProvider
{
    private const string FOLDER = 'framework/live';

    public function register(): void
    {
        $this->app->bind(LiveKeys::class, fn (): LiveKeys => LiveKeys::from(config('monitor.live.key'), (string) config('app.key')));
        $this->app->bind(PublishWindow::class, fn (): PublishWindow => new PublishWindow($this->folder()));
        $this->app->bind(Hub::class, function (Application $app): Hub {
            $address = config('monitor.live.hub');

            return is_string($address) && $address !== ''
                ? $app->make(MercureHub::class, ['address' => $address, 'restFile' => $this->folder().'/rest'])
                : new NoHub;
        });
        $this->app->singleton(ChangeCollector::class, fn (Application $app): ChangeCollector => new ChangeCollector(
            $app->make(Hub::class),
            $app->make(PublishWindow::class),
            $app->make(Listeners::class),
            speaksAtOnce: $app->runningInConsole(),
        ));
    }

    public function boot(ModelChanges $models): void
    {
        $this->loadRoutesFrom(__DIR__.'/routes.php');
        EncryptCookies::except(LiveTicketController::COOKIE);

        RateLimiter::for('live', fn (Request $request): Limit => Limit::perMinute(60)
            ->by('live:'.($request->user()->id ?? $request->ip())));

        Event::listen(EnvironmentChanged::class, function (EnvironmentChanged $event): void {
            $this->app->make(ChangeCollector::class)->environment($event->environmentId, $event->part);
        });
        Event::listen(Logout::class, function (): void {
            Cookie::queue(Cookie::forget(LiveTicketController::COOKIE, LiveTicketController::HUB_PATH));
        });

        $models->listen();

        $this->app->terminating(function (): void {
            if ($this->app->resolved(ChangeCollector::class)) {
                $this->app->make(ChangeCollector::class)->flush();
            }
        });
    }

    private function folder(): string
    {
        $folder = storage_path(self::FOLDER);

        if (! is_dir($folder)) {
            @mkdir($folder, 0700, true);
        }

        return $folder;
    }
}
