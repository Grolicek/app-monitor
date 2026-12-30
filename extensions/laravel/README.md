# Laravel extension

Connects a Laravel application to the monitor. It records requests, jobs, scheduled tasks, commands, exceptions and warnings. It also watches the queues and the scheduler. Records leave after the response through the local agent, so a request never waits for the network.

It needs PHP 8.3 and Laravel 12 or 13.

## Install

```bash
composer require monitor/laravel
php artisan monitor:install
```

The command asks for the two values an application needs and proves the connection.

```dotenv
MONITOR_URL=https://monitor.example.com
MONITOR_TOKEN=
```

Start the agent on the same host with the same two values. It listens on `127.0.0.1:2407`, and `MONITOR_SOCKET` sets another address. Cron has to run `schedule:run` every minute, as for any Laravel schedule.

`php artisan monitor:status` explains in plain words what is wrong. Run `php artisan monitor:deploy v1.2.0` after a deployment and set `MONITOR_RELEASE` to the same version.

## Hooks

```php
use Monitor\Laravel\Facades\Monitor;

Monitor::event('order.paid', ['total' => 120]);
Monitor::heartbeat('importer', everySeconds: 60);
$report = Monitor::measure('build report', fn () => $builder->run());

Monitor::ignore('/internal/*', App\Jobs\Ping::class, NotFoundException::class);
Monitor::beforeSend(function (array $record): ?array {
    unset($record['user']);

    return $record;
});
```

Place `ignore` and `beforeSend` in the `boot` method of a service provider. Returning `null` drops the record.

## Health

`/healthz` reports the database, the cache, the queues and the scheduler. It answers only to its own host until `MONITOR_HEALTH_TOKEN` is set, and then only to that bearer token. Add a class that implements `Monitor\Laravel\Health\HealthCheck` to `health.checks` in `config/monitor.php` for a check of your own.

## Reactions

Create a webhook channel in the monitor that points to `/monitor/webhook`, and put its secret into `MONITOR_WEBHOOK_SECRET`. The application then receives `ProblemOpened`, `ProblemWorsened`, `ProblemReopened` and `ProblemResolved` as ordinary events.

```php
use Monitor\Laravel\Reactions\Events\ProblemOpened;

Event::listen(function (ProblemOpened $event): void {
    if ($event->problem->kind === 'stuck_queue' && $event->problem->isCritical()) {
        Artisan::call('queue:restart');
    }
});
```

## Settings

Everything else is in `config/monitor.php` with a short explanation. Run the tests with `composer test`.
