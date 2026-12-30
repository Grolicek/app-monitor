<?php

declare(strict_types=1);

namespace App\Modules\SelfCheck;

use App\Modules\SelfCheck\Console\PingWatchdogCommand;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;

final class SelfCheckServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__.'/routes.php');
        $this->commands([PingWatchdogCommand::class]);

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->call(fn (SchedulerPulse $pulse) => $pulse->beat())
                ->name('self-check:beat')
                ->everyMinute()
                ->evenInMaintenanceMode();

            $schedule->command(PingWatchdogCommand::class)
                ->everyMinute()
                ->when(fn (): bool => filled(config('monitor.watchdog_url')))
                ->evenInMaintenanceMode();
        });
    }
}
