<?php

declare(strict_types=1);

namespace App\Modules\Export;

use App\Core\Contracts\Exporter;
use App\Core\ModuleRegistry;
use App\Modules\Export\Console\SummarizeExportsCommand;
use App\Modules\Export\Zabbix\ZabbixExporter;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;

final class ExportServiceProvider extends ServiceProvider
{
    public function boot(ModuleRegistry $modules): void
    {
        $modules->register(Exporter::class, ZabbixExporter::class);

        $this->commands([SummarizeExportsCommand::class]);
        $this->loadRoutesFrom(__DIR__.'/routes.php');

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command(SummarizeExportsCommand::class)->everyThirtySeconds()->withoutOverlapping(5)->onOneServer();
        });
    }
}
