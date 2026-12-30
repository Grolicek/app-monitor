<?php

declare(strict_types=1);

namespace App\Modules\System\Sections;

use App\Core\Contracts\DescribesFields;
use App\Core\Contracts\SystemSection;

final class AlertingSection implements DescribesFields, SystemSection
{
    public static function key(): string
    {
        return 'alerting';
    }

    public static function rules(): array
    {
        return [
            'escalateAfterMinutes' => ['required', 'integer', 'between:1,10080'],
            'reminderHours' => ['required', 'integer', 'between:1,720'],
            'quietMinutesAfterRelease' => ['required', 'integer', 'between:0,1440'],
            'resolveAfterDays' => ['required', 'integer', 'between:1,365'],
            'watchdogUrl' => ['nullable', 'string', 'max:1000', 'url:http,https'],
            'healthToken' => ['nullable', 'string', 'min:16', 'max:255', 'regex:/^[\x21-\x7E]+$/'],
        ];
    }

    public static function fields(): array
    {
        return [
            'escalateAfterMinutes' => ['default' => 30],
            'reminderHours' => ['default' => 24],
            'quietMinutesAfterRelease' => ['default' => 5],
            'resolveAfterDays' => ['default' => 14],
            'healthToken' => ['sentTo' => []],
        ];
    }

    public static function configPaths(): array
    {
        return [
            'escalateAfterMinutes' => 'monitor.notifications.escalate_after_minutes',
            'reminderHours' => 'monitor.notifications.reminder_hours',
            'quietMinutesAfterRelease' => 'monitor.notifications.quiet_minutes_after_release',
            'resolveAfterDays' => 'monitor.problems.code_resolve_days',
            'watchdogUrl' => 'monitor.watchdog_url',
            'healthToken' => 'monitor.health.token',
        ];
    }
}
