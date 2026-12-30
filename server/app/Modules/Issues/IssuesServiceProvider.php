<?php

declare(strict_types=1);

namespace App\Modules\Issues;

use App\Core\Contracts\FixRunner;
use App\Core\Contracts\IssueTracker;
use App\Core\Events\ProblemOpened;
use App\Core\Events\ProblemReopened;
use App\Core\Events\ProblemRepeated;
use App\Core\Events\ProblemResolved;
use App\Core\Events\ProblemWorsened;
use App\Core\ModuleRegistry;
use App\Modules\Issues\Console\SyncIssuesCommand;
use App\Modules\Issues\Fixes\GitHubFixRunner;
use App\Modules\Issues\Fixes\GitLabFixRunner;
use App\Modules\Issues\Listeners\QueueIssueUpdate;
use App\Modules\Issues\Trackers\GitHubIssueTracker;
use App\Modules\Issues\Trackers\GitLabIssueTracker;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

final class IssuesServiceProvider extends ServiceProvider
{
    private const array EVENTS = [
        ProblemOpened::class,
        ProblemWorsened::class,
        ProblemRepeated::class,
        ProblemReopened::class,
        ProblemResolved::class,
    ];

    public function boot(ModuleRegistry $modules): void
    {
        $modules->register(IssueTracker::class, GitLabIssueTracker::class);
        $modules->register(IssueTracker::class, GitHubIssueTracker::class);
        $modules->register(FixRunner::class, GitLabFixRunner::class);
        $modules->register(FixRunner::class, GitHubFixRunner::class);

        foreach (self::EVENTS as $event) {
            Event::listen($event, QueueIssueUpdate::class);
        }

        $this->commands([SyncIssuesCommand::class]);
        $this->loadRoutesFrom(__DIR__.'/routes.php');

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command(SyncIssuesCommand::class)->everyFifteenMinutes()->withoutOverlapping(10)->onOneServer();
        });
    }
}
