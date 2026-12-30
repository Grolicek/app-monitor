<?php

declare(strict_types=1);

namespace App\Modules\System\Settings;

use App\Core\Contracts\ConvertsSettings;
use App\Core\Contracts\SystemSection;
use App\Core\ModuleRegistry;
use App\Http\Api\Support\ModuleForms;
use Closure;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\Encryption\StringEncrypter;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Lays the values saved in the interface over the configuration of the server, and takes them off again.
 */
final class SystemSettings
{
    private const string LOCALE = 'monitor.defaults.locale';

    /** @var array<string, mixed> The configuration of the server at every path that was changed so far. */
    private array $server = [];

    /** @var array<string, array<string, mixed>> */
    private array $saved = [];

    /** @var list<string> */
    private array $unreadable = [];

    private ?string $fingerprint = null;

    public function __construct(
        private readonly Application $app,
        private readonly Repository $config,
        private readonly ModuleRegistry $registry,
        private readonly ModuleForms $forms,
        private readonly StringEncrypter $encrypter,
    ) {}

    /**
     * Costs one short query, and more only after a change. Without an answer the values in use stay.
     */
    public function refresh(): void
    {
        try {
            $rows = DB::table('system_settings')->orderBy('section')->pluck('values', 'section')->all();
        } catch (Throwable) {
            return;
        }

        $fingerprint = hash('xxh128', serialize($rows));

        if ($fingerprint === $this->fingerprint || ($rows === [] && $this->fingerprint === null)) {
            return;
        }

        $this->fingerprint = $fingerprint;
        $this->read($rows);
        $this->apply($this->saved);
    }

    /**
     * For the start of a request, a job or a command, before anybody chose a language.
     */
    public function start(): void
    {
        $this->refresh();

        if (array_key_exists(self::LOCALE, $this->server)) {
            $this->app->setLocale((string) $this->config->get(self::LOCALE));
        }
    }

    /**
     * Nothing outside a request knows the address of this server, so links there need the configured one.
     */
    public function startWithoutRequest(): void
    {
        $this->start();

        if (array_key_exists('app.url', $this->server)) {
            $address = (string) $this->config->get('app.url');
            $this->app->make('url')->useOrigin($address);
            $this->app->make('url')->forceScheme((string) parse_url($address, PHP_URL_SCHEME));
        }
    }

    /**
     * Run something with values that are not saved.
     *
     * @template T
     *
     * @param  array<string, mixed>  $values
     * @param  Closure(): T  $callback
     * @return T
     */
    public function using(string $section, array $values, Closure $callback): mixed
    {
        $this->apply([...$this->saved, $section => $values]);

        try {
            return $callback();
        } finally {
            $this->apply($this->saved);
        }
    }

    /**
     * Every field with its value in use, secrets included.
     *
     * @return array<string, mixed>
     */
    public function values(string $section): array
    {
        return [...$this->serverValues($section), ...$this->savedValues($section)];
    }

    /** @return array<string, mixed> */
    public function savedValues(string $section): array
    {
        return array_intersect_key($this->saved[$section] ?? [], $this->section($section)::rules());
    }

    /** @return array<string, mixed> */
    public function serverValues(string $section): array
    {
        $module = $this->section($section);
        $values = [];

        foreach ($module::configPaths() as $field => $path) {
            $values[$field] = $this->server($path);
        }

        if (is_subclass_of($module, ConvertsSettings::class)) {
            $values = [...$values, ...$module::fromConfig($this->server(...))];
        }

        return $this->typed($section, array_map(fn (mixed $value): mixed => $value === '' ? null : $value, $values));
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    public function typed(string $section, array $values): array
    {
        foreach ($this->forms->fields($this->section($section)) as ['name' => $name, 'type' => $type]) {
            $value = $values[$name] ?? null;

            if ($value === null) {
                continue;
            }

            $values[$name] = match ($type) {
                'boolean' => filter_var($value, FILTER_VALIDATE_BOOL),
                'number' => (int) $value,
                default => $value,
            };
        }

        return $values;
    }

    /**
     * Sections whose saved values cannot be decrypted, usually after a change of APP_KEY.
     *
     * @return list<string>
     */
    public function unreadable(): array
    {
        return $this->unreadable;
    }

    /** @return class-string<SystemSection> */
    private function section(string $key): string
    {
        return $this->registry->all(SystemSection::class)[$key];
    }

    private function server(string $path): mixed
    {
        return array_key_exists($path, $this->server) ? $this->server[$path] : $this->config->get($path);
    }

    /** @param  array<string, string>  $rows */
    private function read(array $rows): void
    {
        $this->saved = [];
        $this->unreadable = [];

        foreach (array_intersect_key($rows, $this->registry->all(SystemSection::class)) as $section => $encrypted) {
            try {
                $values = json_decode($this->encrypter->decryptString($encrypted), true);
            } catch (DecryptException) {
                $values = null;
            }

            if (is_array($values)) {
                $this->saved[$section] = $values;
            } else {
                $this->unreadable[] = $section;
            }
        }

        if ($this->unreadable !== [] && $this->app->runningInConsole()) {
            Log::error('Saved settings cannot be decrypted, so the values of the server are in use. Check APP_KEY.', ['sections' => $this->unreadable]);
        }
    }

    /** @param  array<string, array<string, mixed>>  $sections */
    private function apply(array $sections): void
    {
        $this->config->set($this->server);

        foreach ($this->registry->all(SystemSection::class) as $key => $module) {
            if (isset($sections[$key])) {
                $this->set($this->toConfig($module, [...$this->serverValues($key), ...$sections[$key]]));
            }
        }

        if ($this->app->resolved('mail.manager')) {
            $this->app->make('mail.manager')->forgetMailers();
        }
    }

    /**
     * @param  class-string<SystemSection>  $module
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function toConfig(string $module, array $values): array
    {
        $config = [];

        foreach ($module::configPaths() as $field => $path) {
            $config[$path] = $values[$field] ?? null;
        }

        return is_subclass_of($module, ConvertsSettings::class) ? [...$config, ...$module::toConfig($values)] : $config;
    }

    /** @param  array<string, mixed>  $config */
    private function set(array $config): void
    {
        foreach ($config as $path => $value) {
            if (! array_key_exists($path, $this->server)) {
                $this->server[$path] = $this->config->get($path);
            }

            $this->config->set($path, $value);
        }
    }
}
