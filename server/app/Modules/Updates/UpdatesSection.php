<?php

declare(strict_types=1);

namespace App\Modules\Updates;

use App\Core\Contracts\DescribesFields;
use App\Core\Contracts\SystemSection;
use App\Modules\System\Sections\RequiredWhen;

final class UpdatesSection implements DescribesFields, SystemSection
{
    public const string STARTS_AT = '03:00';

    public const int WINDOW_HOURS = 2;

    public static function key(): string
    {
        return 'updates';
    }

    public static function rules(): array
    {
        $whenAutomatic = new RequiredWhen(['isAutomatic' => true]);

        return [
            'isAutomatic' => ['required', 'boolean'],
            'startsAt' => ['nullable', $whenAutomatic, 'string', 'date_format:H:i'],
            'windowHours' => ['nullable', $whenAutomatic, 'integer', 'between:1,24'],
            'days' => ['nullable', 'array', 'list', 'max:7'],
            'days.*' => ['required', 'integer:strict', 'between:1,7', 'distinct'],
            'keepsBackups' => ['required', 'integer', 'between:1,30'],
        ];
    }

    public static function fields(): array
    {
        return [
            'isAutomatic' => ['default' => false],
            'startsAt' => ['type' => 'time', 'default' => self::STARTS_AT],
            'windowHours' => ['default' => self::WINDOW_HOURS],
            'days' => ['type' => 'day_list', 'default' => []],
            'keepsBackups' => ['default' => 5],
        ];
    }

    public static function configPaths(): array
    {
        return [
            'isAutomatic' => 'monitor.updates.is_automatic',
            'startsAt' => 'monitor.updates.starts_at',
            'windowHours' => 'monitor.updates.window_hours',
            'days' => 'monitor.updates.days',
            'keepsBackups' => 'monitor.updates.keeps_backups',
        ];
    }
}
