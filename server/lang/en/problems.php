<?php

declare(strict_types=1);

return [

    'title' => [
        'silence' => ':service is silent',
        'health_critical' => ':service reports a failure',
        'health_critical_named' => ':service reports a failure: :checks',
        'health_warning' => ':service reports a warning',
        'health_warning_named' => ':service reports a warning: :checks',
        'stuck_queue' => 'The queue :queue does not move',
        'failed_job' => 'The job :job failed',
        'task_failed' => 'The scheduled task :task failed',
        'task_missed' => 'The scheduled task :task did not run',
        'task_unfinished' => 'The scheduled task :task did not finish',
        'server_errors' => 'Many requests end with a server error',
        'slow_route' => ':route is slow',
        'certificate' => 'The certificate check :check needs attention',
        'check' => 'The check :check fails',
    ],

    'fact' => [
        'last_contact' => 'Last contact',
        'expected_every' => 'Expected every',
        'waiting' => 'Waiting jobs',
        'reserved' => 'Running jobs',
        'oldest_due' => 'Oldest due job waits',
        'last_heartbeat' => 'Last sign of a worker',
        'queue' => 'Queue',
        'attempt' => 'Attempt',
        'host' => 'Host',
        'recent_count' => 'In the last :minutes minutes',
        'happened_in' => 'Happened in',
        'schedule' => 'Schedule',
        'last_run' => 'Last run',
        'last_start' => 'Started',
        'due' => 'Was due',
        'failures_in_a_row' => 'Failed or missed in a row',
        'server_errors' => 'Server errors',
        'requests' => 'Requests',
        'share' => 'Share',
        'route' => 'Most affected route',
        'slowest' => 'Slowest 5% take over',
        'limit' => 'Limit',
        'result' => 'Result',
        'last_check' => 'Last measured',
    ],

    'decimal_mark' => '.',
    'percent' => ':value%',
    'time_format' => 'D MMM YYYY, HH:mm z',

];
