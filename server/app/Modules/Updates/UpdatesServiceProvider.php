<?php

declare(strict_types=1);

namespace App\Modules\Updates;

use App\Core\Contracts\SystemSection;
use App\Core\ModuleRegistry;
use App\Modules\Updates\Console\AvailableCommand;
use App\Modules\Updates\Console\PollCommand;
use App\Modules\Updates\Console\ReportCommand;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;

final class UpdatesServiceProvider extends ServiceProvider
{
    public function boot(ModuleRegistry $modules): void
    {
        $modules->register(SystemSection::class, UpdatesSection::class);
        $this->loadRoutesFrom(__DIR__.'/routes.php');
        $this->commands([PollCommand::class, AvailableCommand::class, ReportCommand::class]);

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->call(fn (UpdateDesk $desk) => $desk->closeAbandoned())
                ->name('updates:close-abandoned')
                ->everyFiveMinutes();
        });
    }
}
