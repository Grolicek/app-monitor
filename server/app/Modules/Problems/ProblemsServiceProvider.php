<?php

declare(strict_types=1);

namespace App\Modules\Problems;

use App\Core\Contracts\Channel;
use App\Core\Contracts\Detector;
use App\Core\Contracts\ProblemRecorder;
use App\Core\Events\IssueFloodStarted;
use App\Core\Events\ProblemResolved;
use App\Core\ModuleRegistry;
use App\Modules\Problems\Channels\MailChannel;
use App\Modules\Problems\Channels\NextcloudTalkChannel;
use App\Modules\Problems\Channels\WebhookChannel;
use App\Modules\Problems\Console\EvaluateProblemsCommand;
use App\Modules\Problems\Detectors\CertificateDetector;
use App\Modules\Problems\Detectors\CheckDetector;
use App\Modules\Problems\Detectors\ExceptionDetector;
use App\Modules\Problems\Detectors\FailedJobDetector;
use App\Modules\Problems\Detectors\HealthDetector;
use App\Modules\Problems\Detectors\ScheduledTaskDetector;
use App\Modules\Problems\Detectors\ServerErrorsDetector;
use App\Modules\Problems\Detectors\SilenceDetector;
use App\Modules\Problems\Detectors\SlowRouteDetector;
use App\Modules\Problems\Detectors\StuckQueueDetector;
use App\Modules\Problems\Notifications\SendIssueFlood;
use App\Modules\Problems\Notifications\SendRecovery;
use App\Modules\Problems\Recording\DatabaseProblemRecorder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\ServiceProvider;

final class ProblemsServiceProvider extends ServiceProvider
{
    /**
     * A cause comes before what it explains, so failed jobs stand before exceptions and exceptions before server errors.
     */
    private const array DETECTORS = [
        SilenceDetector::class,
        HealthDetector::class,
        CheckDetector::class,
        CertificateDetector::class,
        StuckQueueDetector::class,
        ScheduledTaskDetector::class,
        FailedJobDetector::class,
        ExceptionDetector::class,
        ServerErrorsDetector::class,
        SlowRouteDetector::class,
    ];

    private const array CHANNELS = [
        MailChannel::class,
        NextcloudTalkChannel::class,
        WebhookChannel::class,
    ];

    public function register(): void
    {
        $this->app->bind(ProblemRecorder::class, DatabaseProblemRecorder::class);
    }

    public function boot(ModuleRegistry $modules, Dispatcher $events): void
    {
        $this->loadRoutesFrom(__DIR__.'/routes.php');
        $this->loadViewsFrom(__DIR__.'/views', 'problems');

        foreach (self::DETECTORS as $detector) {
            $modules->register(Detector::class, $detector);
        }

        foreach (self::CHANNELS as $channel) {
            $modules->register(Channel::class, $channel);
        }

        $events->listen(ProblemResolved::class, SendRecovery::class);
        $events->listen(IssueFloodStarted::class, SendIssueFlood::class);

        $this->commands([EvaluateProblemsCommand::class]);
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command(EvaluateProblemsCommand::class)->everyMinute();
        });
    }
}
