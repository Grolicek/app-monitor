<?php

declare(strict_types=1);

return [

    'product' => json_decode((string) file_get_contents(base_path('../product.json')), true),

    'ingest' => [
        'session_ttl_seconds' => 3600,
        'maximum_bytes' => (int) env('MONITOR_INGEST_MAXIMUM_BYTES', 25_000_000),
        'requests_per_minute' => (int) env('MONITOR_INGEST_REQUESTS_PER_MINUTE', 600),
    ],

    'retention' => [
        'event_days' => (int) env('MONITOR_EVENT_DAYS', 14),
        'minute_metric_hours' => 48,
        'hour_metric_days' => (int) env('MONITOR_METRIC_DAYS', 395),
        'queue_sample_days' => 14,
    ],

    'limits' => [
        'silence_minutes' => 3,
        'health_warning_minutes' => 5,
        'health_critical_minutes' => 2,
        'queue_warning_seconds' => 300,
        'queue_critical_seconds' => 900,
        'job_failures_critical_per_hour' => 10,
        'task_late_minutes' => 5,
        'task_critical_failures' => 3,
        'exception_critical_count' => 50,
        'exception_critical_minutes' => 10,
        'server_error_warning_percent' => 1,
        'server_error_warning_count' => 10,
        'server_error_critical_percent' => 5,
        'server_error_critical_count' => 20,
        'slow_route_milliseconds' => 2000,
        'slow_route_minutes' => 15,
        'certificate_warning_days' => 21,
        'certificate_critical_days' => 7,
    ],

    'health' => [
        'token' => env('MONITOR_HEALTH_TOKEN'),
    ],

    'live' => [
        'hub' => env('MONITOR_LIVE_HUB'),
        'key' => env('MONITOR_LIVE_KEY'),
    ],

    'watchdog_url' => env('MONITOR_WATCHDOG_URL'),

    'network' => [
        'allow_private' => (bool) env('MONITOR_ALLOW_PRIVATE_NETWORKS', true),
    ],

    'problems' => [
        'code_resolve_days' => 14,
        'flapping_minutes' => 15,
        'flapping_hold_minutes' => 5,
        'dependency_hold_minutes' => 2,
    ],

    'notifications' => [
        'escalate_after_minutes' => 30,
        'reminder_hours' => 24,
        'digest_time' => '08:00',
        'quiet_minutes_after_release' => 5,
    ],

    'issues' => [
        'minimum_occurrences' => 3,
        'maximum_per_project_per_hour' => 5,
    ],

];
