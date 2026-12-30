<?php

declare(strict_types=1);

namespace App\Modules\System\Sections;

use App\Core\Contracts\ConvertsSettings;
use App\Core\Contracts\DescribesFields;
use App\Core\Contracts\SystemSection;
use Closure;
use Illuminate\Validation\Rule;

final class GeneralSection implements ConvertsSettings, DescribesFields, SystemSection
{
    public static function key(): string
    {
        return 'general';
    }

    public static function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:60'],
            'url' => ['required', 'string', 'max:255', 'url:http,https', 'regex:~^https?://[^/?#@\s]+/?$~i'],
            'locale' => ['required', Rule::in(['en', 'sk'])],
            'timezone' => ['required', 'timezone:all'],
        ];
    }

    public static function fields(): array
    {
        return [
            'name' => ['default' => config('monitor.defaults.name')],
            'url' => ['default' => 'http://localhost'],
            'locale' => ['default' => 'en'],
            'timezone' => ['default' => 'UTC'],
        ];
    }

    public static function configPaths(): array
    {
        return [
            'name' => 'monitor.product.name',
            'url' => 'app.url',
            'locale' => 'monitor.defaults.locale',
            'timezone' => 'monitor.defaults.timezone',
        ];
    }

    public static function toConfig(array $values): array
    {
        $isSenderNamedLikeProduct = config('mail.from.name') === config('monitor.defaults.name');

        return [
            'app.url' => rtrim((string) $values['url'], '/'),
            'app.name' => $values['name'],
            ...($isSenderNamedLikeProduct ? ['mail.from.name' => $values['name']] : []),
        ];
    }

    public static function fromConfig(Closure $server): array
    {
        return [];
    }
}
