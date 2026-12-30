<?php

declare(strict_types=1);
use Monitor\Laravel\Health\Checks\CacheCheck;
use Monitor\Laravel\Health\Checks\DatabaseCheck;
use Monitor\Laravel\Health\Checks\QueueCheck;
use Monitor\Laravel\Health\Checks\SchedulerCheck;

return [

    /*
    |--------------------------------------------------------------------------
    | Connection
    |--------------------------------------------------------------------------
    |
    | The address of the monitor and the token of this environment. Nothing is
    | recorded while the token is empty, so a local copy stays silent.
    |
    */

    'url' => env('MONITOR_URL'),
    'token' => env('MONITOR_TOKEN'),
    'enabled' => env('MONITOR_ENABLED', true),
    'release' => env('MONITOR_RELEASE'),

    /*
    |--------------------------------------------------------------------------
    | Local agent
    |--------------------------------------------------------------------------
    |
    | Records go to the agent on this address after the response was sent. One
    | delivery never takes longer than the timeout, which is in seconds.
    |
    */

    'socket' => [
        'address' => env('MONITOR_SOCKET', '127.0.0.1:2407'),
        'timeout' => env('MONITOR_SOCKET_TIMEOUT', 0.1),
    ],

    /*
    |--------------------------------------------------------------------------
    | Records
    |--------------------------------------------------------------------------
    |
    | Choose what is recorded. Log messages below the level are left out, and
    | null leaves out all of them. Names in the ignore list are route paths,
    | jobs, commands, tasks or exception classes, and may contain a star.
    |
    */

    'record' => [
        'requests' => env('MONITOR_REQUESTS', true),
        'jobs' => env('MONITOR_JOBS', true),
        'schedule' => env('MONITOR_SCHEDULE', true),
        'commands' => env('MONITOR_COMMANDS', true),
        'exceptions' => env('MONITOR_EXCEPTIONS', true),
        'source_code' => env('MONITOR_SOURCE_CODE', true),
        'log_level' => env('MONITOR_LOG_LEVEL', 'warning'),
    ],

    'ignore' => [
        '/up',
        '/healthz',
    ],

    /*
    |--------------------------------------------------------------------------
    | Queues
    |--------------------------------------------------------------------------
    |
    | Queues are found through the running workers. List them here, separated
    | by commas and written as connection:queue, to set them by hand instead.
    |
    */

    'queues' => env('MONITOR_QUEUES'),

    /*
    |--------------------------------------------------------------------------
    | Health report
    |--------------------------------------------------------------------------
    |
    | Without a token the report answers only to its own host. With a token it
    | answers to every request that carries it as a bearer token.
    |
    */

    'health' => [
        'enabled' => env('MONITOR_HEALTH', true),
        'path' => env('MONITOR_HEALTH_PATH', 'healthz'),
        'token' => env('MONITOR_HEALTH_TOKEN'),
        'cache_seconds' => 10,
        'checks' => [
            DatabaseCheck::class,
            CacheCheck::class,
            QueueCheck::class,
            SchedulerCheck::class,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Reactions
    |--------------------------------------------------------------------------
    |
    | The monitor calls this path when a problem starts, changes or ends. The
    | path exists only when the secret of the webhook channel is set.
    |
    */

    'reactions' => [
        'path' => env('MONITOR_WEBHOOK_PATH', 'monitor/webhook'),
        'secret' => env('MONITOR_WEBHOOK_SECRET'),
    ],

];
