<?php

declare(strict_types=1);

namespace App\Modules\Ingest;

use App\Core\Contracts\EventStore;
use App\Core\Contracts\Source;
use App\Core\ModuleRegistry;
use App\Models\Environment;
use App\Models\Project;
use App\Modules\Ingest\Console\PruneCommand;
use App\Modules\Ingest\Security\EnvironmentDirectory;
use App\Modules\Ingest\Sources\JsonEventSource;
use App\Modules\Ingest\Sources\NightwatchSource;
use App\Modules\Ingest\Storage\PostgresEventStore;
use Closure;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull;
use Illuminate\Foundation\Http\Middleware\TrimStrings;
use Illuminate\Http\Request;
use Illuminate\Support\ServiceProvider;

final class IngestServiceProvider extends ServiceProvider
{
    private const array MACHINE_PATHS = ['api/ingest/*', 'api/v1/ingest/*', 'api/deployments', 'api/agent-auth'];

    public function register(): void
    {
        $this->app->singleton(EventStore::class, PostgresEventStore::class);
    }

    public function boot(ModuleRegistry $modules): void
    {
        $modules->register(Source::class, NightwatchSource::class);
        $modules->register(Source::class, JsonEventSource::class);

        $this->loadRoutesFrom(__DIR__.'/routes.php');
        $this->leaveMachineBodiesUntouched();
        $this->forgetChangedEnvironments();

        if ($this->app->runningInConsole()) {
            $this->commands([PruneCommand::class]);
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command(PruneCommand::class)->hourlyAt(17)->withoutOverlapping(55);
        });
    }

    /**
     * The middleware for browser forms walks through every value of a body, which costs more than storing a batch.
     */
    private function leaveMachineBodiesUntouched(): void
    {
        $isMachine = static fn (Request $request): bool => $request->is(...self::MACHINE_PATHS);

        TrimStrings::skipWhen($isMachine);
        ConvertEmptyStringsToNull::skipWhen($isMachine);
    }

    private function forgetChangedEnvironments(): void
    {
        $forget = $this->forgetEnvironment();

        Environment::updated($forget);
        Environment::deleted($forget);
        Project::deleting(static function (Project $project) use ($forget): void {
            $project->environments()->get()->each($forget);
        });
    }

    private function forgetEnvironment(): Closure
    {
        return function (Environment $environment): void {
            $this->app->make(EnvironmentDirectory::class)->forget($environment);
        };
    }
}
