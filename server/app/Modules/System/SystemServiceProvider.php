<?php

declare(strict_types=1);

namespace App\Modules\System;

use App\Core\Contracts\SystemSection;
use App\Core\ModuleRegistry;
use App\Modules\System\Console\AdministratorCommand;
use App\Modules\System\Console\PruneAuditCommand;
use App\Modules\System\Console\SettingsCommand;
use App\Modules\System\Sections\AlertingSection;
use App\Modules\System\Sections\DataSection;
use App\Modules\System\Sections\DirectorySection;
use App\Modules\System\Sections\GeneralSection;
use App\Modules\System\Sections\MailSection;
use App\Modules\System\Sections\SecuritySection;
use App\Modules\System\Sections\SignOnSection;
use App\Modules\System\Settings\SystemSettings;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

final class SystemServiceProvider extends ServiceProvider
{
    /** The first one is applied first, and a later one may build on it. */
    private const array SECTIONS = [
        GeneralSection::class,
        MailSection::class,
        DirectorySection::class,
        SignOnSection::class,
        SecuritySection::class,
        DataSection::class,
        AlertingSection::class,
    ];

    /** They prepare the server and often run before the database exists. */
    private const array COMMANDS_WITHOUT_SETTINGS = ['migrate*', 'db:*', '*:cache', '*:clear', 'key:generate', 'package:discover', 'make:*', 'list', 'help'];

    private const array CONNECTIONS_OF_THIS_PROCESS = ['sync', 'deferred'];

    public function register(): void
    {
        $this->app->singleton(SystemSettings::class);
    }

    public function boot(ModuleRegistry $modules): void
    {
        foreach (self::SECTIONS as $section) {
            $modules->register(SystemSection::class, $section);
        }

        $this->loadRoutesFrom(__DIR__.'/routes.php');
        $this->commands([AdministratorCommand::class, SettingsCommand::class, PruneAuditCommand::class]);
        $this->applyOutsideRequests();

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command(PruneAuditCommand::class)->dailyAt('03:41');
        });
    }

    private function applyOutsideRequests(): void
    {
        Event::listen(CommandStarting::class, function (CommandStarting $event): void {
            if (! Str::is(self::COMMANDS_WITHOUT_SETTINGS, (string) $event->command)) {
                $this->app->make(SystemSettings::class)->startWithoutRequest();
            }
        });
        Event::listen(JobProcessing::class, function (JobProcessing $event): void {
            if (! in_array($event->connectionName, self::CONNECTIONS_OF_THIS_PROCESS, true)) {
                $this->app->make(SystemSettings::class)->startWithoutRequest();
            }
        });
    }
}
