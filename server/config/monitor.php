<?php

declare(strict_types=1);

return [

    'product' => json_decode((string) file_get_contents(base_path('../product.json')), true),

    'version' => env('MONITOR_VERSION') ?: 'dev',

    'setup' => [
        'code' => env('MONITOR_SETUP_CODE'),
    ],

    'hints' => [
        'timezone' => env('MONITOR_HINT_TIMEZONE'),
        'locale' => env('MONITOR_HINT_LOCALE'),
        'hostname' => env('MONITOR_HINT_HOSTNAME'),
        'domain' => env('MONITOR_HINT_DOMAIN'),
        'engine' => env('MONITOR_HINT_ENGINE'),
        'repository' => env('MONITOR_HINT_REPOSITORY'),
    ],

    'updates' => [
        'is_automatic' => false,
        'starts_at' => '03:00',
        'window_hours' => 2,
        'days' => [],
        'keeps_backups' => 5,
    ],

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

    'defaults' => [
        'name' => json_decode((string) file_get_contents(base_path('../product.json')), true)['name'],
        'locale' => env('APP_LOCALE', 'en'),
        'timezone' => env('MONITOR_TIMEZONE', 'UTC'),
    ],

    'directory' => [
        'is_enabled' => (bool) env('MONITOR_DIRECTORY_ENABLED', false),
        'label' => env('MONITOR_DIRECTORY_LABEL', 'Active Directory'),
        'password_url' => env('MONITOR_DIRECTORY_PASSWORD_URL'),
        'hosts' => array_values(array_filter(array_map(trim(...), explode(',', (string) env('MONITOR_DIRECTORY_HOSTS', ''))))),
        'port' => (int) env('MONITOR_DIRECTORY_PORT', 636),
        'encryption' => env('MONITOR_DIRECTORY_ENCRYPTION', 'ldaps'),
        'verifies_certificate' => (bool) env('MONITOR_DIRECTORY_VERIFIES_CERTIFICATE', true),
        'ca_certificate' => env('MONITOR_DIRECTORY_CA_CERTIFICATE'),
        'base_dn' => env('MONITOR_DIRECTORY_BASE_DN'),
        'bind_username' => env('MONITOR_DIRECTORY_BIND_USERNAME'),
        'bind_password' => env('MONITOR_DIRECTORY_BIND_PASSWORD'),
        'user_filter' => env('MONITOR_DIRECTORY_USER_FILTER', '(&(objectCategory=person)(objectClass=user))'),
        'username_attribute' => env('MONITOR_DIRECTORY_USERNAME_ATTRIBUTE', 'sAMAccountName'),
        'name_attribute' => env('MONITOR_DIRECTORY_NAME_ATTRIBUTE', 'displayName'),
        'email_attribute' => env('MONITOR_DIRECTORY_EMAIL_ATTRIBUTE', 'mail'),
        'id_attribute' => env('MONITOR_DIRECTORY_ID_ATTRIBUTE', 'objectGUID'),
        'creates_accounts' => false,
        'workspace_id' => null,
        'group_roles' => [],
        'default_role' => null,
        'syncs_hourly' => true,
    ],

    'security' => [
        'allows_password_sign_in' => (bool) env('MONITOR_ALLOW_PASSWORD_SIGN_IN', true),
        'requires_two_factor' => env('MONITOR_REQUIRE_TWO_FACTOR', 'nobody'),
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
