<?php

declare(strict_types=1);

namespace App\Modules\Checks;

use App\Core\Contracts\Check;
use App\Core\ModuleRegistry;
use App\Modules\Checks\Certificates\CertificateReader;
use App\Modules\Checks\Certificates\TlsCertificateReader;
use App\Modules\Checks\Checks\CertificateCheck;
use App\Modules\Checks\Checks\HealthReportCheck;
use App\Modules\Checks\Checks\HttpCheck;
use App\Modules\Checks\Console\RunDueChecksCommand;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;

final class ChecksServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(CertificateReader::class, TlsCertificateReader::class);
    }

    public function boot(ModuleRegistry $modules): void
    {
        $modules->register(Check::class, HttpCheck::class);
        $modules->register(Check::class, CertificateCheck::class);
        $modules->register(Check::class, HealthReportCheck::class);

        $this->commands([RunDueChecksCommand::class]);
        $this->loadRoutesFrom(__DIR__.'/routes.php');

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command(RunDueChecksCommand::class)->everyMinute()->withoutOverlapping(2)->onOneServer();
        });
    }
}
