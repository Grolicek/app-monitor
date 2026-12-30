<?php

declare(strict_types=1);

namespace App\Modules\System\Sections;

use App\Core\Contracts\ConvertsSettings;
use App\Core\Contracts\DescribesFields;
use App\Core\Contracts\SystemSection;
use App\Core\Contracts\TestsSettings;
use App\Core\Data\TestOutcome;
use App\Core\Languages;
use App\Modules\Setup\Reach\AddressTest;
use Closure;

final readonly class GeneralSection implements ConvertsSettings, DescribesFields, SystemSection, TestsSettings
{
    public function __construct(private AddressTest $address) {}

    public static function key(): string
    {
        return 'general';
    }

    public static function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:60'],
            'url' => ['required', 'string', 'max:255', 'url:http,https', 'regex:~^https?://[^/?#@\s]+/?$~i'],
            'locale' => ['required', Languages::rule()],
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

    public function test(array $input): TestOutcome
    {
        $origin = $input['origin'] ?? null;

        return $this->address->run((string) config('app.url'), is_string($origin) ? $origin : null);
    }
}
