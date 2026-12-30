<?php

declare(strict_types=1);

namespace Monitor\Laravel;

use Illuminate\Console\Events\CommandStarting;
use Illuminate\Console\Events\ScheduledBackgroundTaskFinished;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Console\Events\ScheduledTaskSkipped;
use Illuminate\Console\Events\ScheduledTaskStarting;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Console\Kernel as ConsoleKernelContract;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Foundation\CachesConfiguration;
use Illuminate\Contracts\Foundation\CachesRoutes;
use Illuminate\Contracts\Http\Kernel as HttpKernelContract;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;
use Illuminate\Foundation\Events\Terminating;
use Illuminate\Foundation\Exceptions\Handler;
use Illuminate\Foundation\Http\Kernel as HttpKernel;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Events\JobReleasedAfterException;
use Illuminate\Queue\Events\Looping;
use Illuminate\Queue\Events\WorkerStopping;
use Illuminate\Queue\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Monitor\Laravel\Beat\Beat;
use Monitor\Laravel\Beat\KnownQueues;
use Monitor\Laravel\Health\HealthController;
use Monitor\Laravel\Reactions\WebhookController;
use Monitor\Laravel\Recording\CommandRecorder;
use Monitor\Laravel\Recording\ExceptionRecorder;
use Monitor\Laravel\Recording\JobRecorder;
use Monitor\Laravel\Recording\LogRecorder;
use Monitor\Laravel\Recording\Recorder;
use Monitor\Laravel\Recording\RequestRecorder;
use Monitor\Laravel\Recording\StackTrace;
use Monitor\Laravel\Recording\TaskRecorder;
use Monitor\Laravel\Sending\Delivery;
use Monitor\Laravel\Sending\LocalSocket;
use Throwable;

final class MonitorServiceProvider extends ServiceProvider
{
    private const int EVERY_THRESHOLD = -1;

    private const string CONFIG_FILE = __DIR__.'/../config/monitor.php';

    private Settings $settings;

    public function register(): void
    {
        $this->mergeConfigFrom(self::CONFIG_FILE, 'monitor');
        $settings = $this->settings = Settings::from((array) $this->app->make('config')->get('monitor'));
        $isConsole = $this->app->runningInConsole();

        $this->app->instance(Settings::class, $settings);
        $this->app->singletonIf(Delivery::class, static fn (Application $app): Delivery => new LocalSocket(
            $settings->socketAddress,
            $settings->token,
            $settings->socketTimeout,
            $app->storagePath('framework/monitor-rest'),
        ));
        $this->app->singleton(Recorder::class, static fn (Application $app): Recorder => new Recorder(
            $app->make(Delivery::class),
            $settings->isEnabled,
            $isConsole,
            $settings->release,
            $settings->ignored,
        ));
        $this->app->singleton(LogRecorder::class, static fn (Application $app): LogRecorder => new LogRecorder(
            $app->make(Recorder::class),
            (string) $settings->logLevel,
        ));
        $this->app->singleton(ExceptionRecorder::class, static fn (Application $app): ExceptionRecorder => new ExceptionRecorder(
            $app->make(Recorder::class),
            new StackTrace($app->basePath(), $settings->includesSourceCode),
        ));
        $this->app->singleton(Monitor::class);
        $this->app->singleton(KnownQueues::class);

        if (! $settings->isEnabled) {
            return;
        }

        try {
            $this->listen($isConsole);
        } catch (Throwable) {
            return;
        }
    }

    public function boot(): void
    {
        $this->registerRoutes();

        if (! $this->app->runningInConsole()) {
            return;
        }

        $this->publishes([self::CONFIG_FILE => $this->app->configPath('monitor.php')], 'monitor-config');
        $this->commands([
            Console\InstallCommand::class,
            Console\StatusCommand::class,
            Console\DeployCommand::class,
            Console\BeatCommand::class,
        ]);

        if ($this->settings->isEnabled) {
            $this->callAfterResolving(Schedule::class, static function (Schedule $schedule): void {
                $schedule->call(static fn (Beat $beat) => $beat->run() || true)
                    ->name(Beat::TASK_NAME)
                    ->everyMinute()
                    ->evenInMaintenanceMode();
            });
        }
    }

    /**
     * A published file of an earlier version keeps working, because missing keys of a group are filled in.
     *
     * @param  string  $path
     * @param  string  $key
     */
    protected function mergeConfigFrom($path, $key): void
    {
        if ($this->app instanceof CachesConfiguration && $this->app->configurationIsCached()) {
            return;
        }

        $config = $this->app->make('config');
        $merged = require $path;

        foreach ((array) $config->get($key) as $name => $value) {
            $isGroup = is_array($value) && ! array_is_list($value) && is_array($merged[$name] ?? null);
            $merged[$name] = $isGroup ? [...$merged[$name], ...$value] : $value;
        }

        $config->set($key, $merged);
    }

    private function registerRoutes(): void
    {
        if ($this->app instanceof CachesRoutes && $this->app->routesAreCached()) {
            return;
        }

        if ($this->settings->hasHealthReport) {
            Route::get($this->settings->healthPath, HealthController::class)->name('monitor.health');
        }

        if ($this->settings->webhookSecret !== '') {
            Route::post($this->settings->webhookPath, WebhookController::class)->name('monitor.webhook');
        }
    }

    private function listen(bool $isConsole): void
    {
        $events = $this->app->make(Dispatcher::class);

        if ($this->settings->recordsExceptions) {
            $this->recordExceptions();
        }

        if ($this->settings->logLevel !== null) {
            $app = $this->app;
            $events->listen(MessageLogged::class, static function (MessageLogged $event) use ($app): void {
                $app->make(LogRecorder::class)($event);
            });
        }

        $this->passTraceToJobs();

        if ($isConsole) {
            $this->recordConsole($events);
        } else {
            $this->app->make(Monitor::class);
            $this->recordRequests($events);
        }
    }

    private function recordExceptions(): void
    {
        $app = $this->app;

        $this->callAfterResolving(ExceptionHandler::class, static function (ExceptionHandler $handler) use ($app): void {
            if ($handler instanceof Handler) {
                $handler->reportable(static function (Throwable $exception) use ($app): void {
                    $app->make(ExceptionRecorder::class)($exception);
                });
            }
        });
    }

    /**
     * The list of callbacks belongs to the process, while a long running server resolves the queue in every request.
     */
    private function passTraceToJobs(): void
    {
        $recorder = $this->app->make(Recorder::class);
        $isPassed = false;

        $this->callAfterResolving('queue', static function () use ($recorder, &$isPassed): void {
            if ($isPassed) {
                return;
            }

            $isPassed = true;
            Queue::createPayloadUsing(static fn (): array => [JobRecorder::TRACE_KEY => $recorder->execution()->traceId()]);
        });
    }

    private function recordRequests(Dispatcher $events): void
    {
        $recorder = new RequestRecorder($this->app->make(Recorder::class), $this->settings->recordsRequests);
        $events->listen(Terminating::class, static function () use ($recorder): void {
            $recorder->answered();
        });
        $this->callAfterResolving(HttpKernelContract::class, static function (HttpKernelContract $kernel) use ($recorder): void {
            if ($kernel instanceof HttpKernel) {
                $kernel->whenRequestLifecycleIsLongerThan(self::EVERY_THRESHOLD, $recorder);
            }
        });
    }

    private function recordConsole(Dispatcher $events): void
    {
        if ($this->settings->recordsCommands) {
            $this->recordCommands($events);
        }

        if ($this->settings->recordsJobs) {
            $jobs = $this->app->make(JobRecorder::class);
            $events->listen(JobProcessing::class, $jobs->processing(...));
            $events->listen([JobProcessed::class, JobReleasedAfterException::class, JobFailed::class], $jobs->attempted(...));
        }

        if ($this->settings->recordsSchedule) {
            $tasks = new TaskRecorder($this->app->make(Recorder::class), $this->app->basePath());
            $events->listen(ScheduledTaskStarting::class, $tasks->starting(...));
            $events->listen(ScheduledTaskFinished::class, $tasks->finished(...));
            $events->listen(ScheduledTaskFailed::class, $tasks->failed(...));
            $events->listen(ScheduledTaskSkipped::class, $tasks->skipped(...));
            $events->listen(ScheduledBackgroundTaskFinished::class, $tasks->finishedInBackground(...));
        }

        $this->followWorkers($events);
    }

    private function recordCommands(Dispatcher $events): void
    {
        $commands = $this->app->make(CommandRecorder::class);
        $events->listen(CommandStarting::class, $commands->starting(...));
        $this->callAfterResolving(ConsoleKernelContract::class, static function (ConsoleKernelContract $kernel) use ($commands): void {
            if ($kernel instanceof ConsoleKernel) {
                $kernel->whenCommandLifecycleIsLongerThan(self::EVERY_THRESHOLD, $commands->finished(...));
            }
        });
    }

    /**
     * Listeners of the loop answer nothing, because false would pause the worker.
     */
    private function followWorkers(Dispatcher $events): void
    {
        $app = $this->app;
        $recorder = $this->app->make(Recorder::class);

        $events->listen(Looping::class, static function (Looping $event) use ($app, $recorder): void {
            $recorder->flush();
            $app->make(KnownQueues::class)->served($event);
        });
        $events->listen(WorkerStopping::class, static function () use ($recorder): void {
            $recorder->flush();
        });
    }
}
