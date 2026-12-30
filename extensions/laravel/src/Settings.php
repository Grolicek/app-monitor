<?php

declare(strict_types=1);

namespace Monitor\Laravel;

use Illuminate\Support\Arr;

final readonly class Settings
{
    /**
     * @param  list<string>  $ignored
     * @param  list<string>  $queues
     * @param  list<class-string>  $healthChecks
     */
    public function __construct(
        public bool $isEnabled,
        public string $url,
        public string $token,
        public string $release,
        public string $socketAddress,
        public float $socketTimeout,
        public bool $recordsRequests,
        public bool $recordsJobs,
        public bool $recordsSchedule,
        public bool $recordsCommands,
        public bool $recordsExceptions,
        public bool $includesSourceCode,
        public ?string $logLevel,
        public array $ignored,
        public array $queues,
        public bool $hasHealthReport,
        public string $healthPath,
        public string $healthToken,
        public int $healthCacheSeconds,
        public array $healthChecks,
        public string $webhookPath,
        public string $webhookSecret,
    ) {}

    /**
     * @param  array<string, mixed>  $config
     */
    public static function from(array $config): self
    {
        $token = self::text($config, 'token');
        $logLevel = strtolower(self::text($config, 'record.log_level'));

        return new self(
            isEnabled: self::flag($config, 'enabled') && $token !== '',
            url: rtrim(self::text($config, 'url'), '/'),
            token: $token,
            release: self::text($config, 'release'),
            socketAddress: self::text($config, 'socket.address', '127.0.0.1:2407'),
            socketTimeout: max(0.01, min(0.5, (float) Arr::get($config, 'socket.timeout', 0.1))),
            recordsRequests: self::flag($config, 'record.requests'),
            recordsJobs: self::flag($config, 'record.jobs'),
            recordsSchedule: self::flag($config, 'record.schedule'),
            recordsCommands: self::flag($config, 'record.commands'),
            recordsExceptions: self::flag($config, 'record.exceptions'),
            includesSourceCode: self::flag($config, 'record.source_code'),
            logLevel: $logLevel === '' ? null : $logLevel,
            ignored: self::names($config, 'ignore'),
            queues: self::names($config, 'queues'),
            hasHealthReport: self::flag($config, 'health.enabled'),
            healthPath: self::text($config, 'health.path', 'healthz'),
            healthToken: self::text($config, 'health.token'),
            healthCacheSeconds: max(0, (int) Arr::get($config, 'health.cache_seconds', 10)),
            healthChecks: self::names($config, 'health.checks'),
            webhookPath: self::text($config, 'reactions.path', 'monitor/webhook'),
            webhookSecret: self::text($config, 'reactions.secret'),
        );
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private static function text(array $config, string $key, string $default = ''): string
    {
        $value = Arr::get($config, $key);

        return is_scalar($value) && $value !== '' && $value !== false ? trim((string) $value) : $default;
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private static function flag(array $config, string $key): bool
    {
        return filter_var(Arr::get($config, $key, true), FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * @param  array<string, mixed>  $config
     * @return list<string>
     */
    private static function names(array $config, string $key): array
    {
        $value = Arr::get($config, $key) ?? [];
        $names = is_string($value) ? explode(',', $value) : (array) $value;

        return array_values(array_filter(array_map(
            static fn (mixed $name): string => is_string($name) ? trim($name) : '',
            $names,
        )));
    }
}
