<?php

declare(strict_types=1);

namespace Monitor\Laravel\Health;

use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Container\Container;
use LogicException;
use Monitor\Laravel\Settings;
use Monitor\Laravel\Support\Moment;
use Throwable;

final readonly class HealthReport
{
    private const string CACHE_KEY = 'monitor:health';

    public function __construct(
        private Container $container,
        private Cache $cache,
        private Settings $settings,
    ) {}

    /**
     * @return array{status: string, releaseId?: string, checks: array<string, list<array<string, mixed>>>}
     */
    public function read(): array
    {
        $report = $this->cached();

        if ($report !== null) {
            return $report;
        }

        $report = $this->build();

        try {
            if ($this->settings->healthCacheSeconds > 0) {
                $this->cache->put(self::CACHE_KEY, $report, $this->settings->healthCacheSeconds);
            }
        } catch (Throwable) {
            return $report;
        }

        return $report;
    }

    /**
     * @return array{status: string, releaseId?: string, checks: array<string, list<array<string, mixed>>>}|null
     */
    private function cached(): ?array
    {
        try {
            $report = $this->settings->healthCacheSeconds > 0 ? $this->cache->get(self::CACHE_KEY) : null;
        } catch (Throwable) {
            return null;
        }

        return is_array($report) && isset($report['status'], $report['checks']) ? $report : null;
    }

    /**
     * @return array{status: string, releaseId?: string, checks: array<string, list<array<string, mixed>>>}
     */
    private function build(): array
    {
        $status = HealthStatus::Pass;
        $checks = [];

        foreach ($this->settings->healthChecks as $class) {
            [$name, $result] = $this->run($class);
            $status = $status->worse($result->status);
            $checks[$name][] = [...$result->toArray(), 'time' => Moment::now()];
        }

        $report = ['status' => $status->value];

        if ($this->settings->release !== '') {
            $report['releaseId'] = $this->settings->release;
        }

        return [...$report, 'checks' => $checks];
    }

    /**
     * @param  class-string  $class
     * @return array{string, HealthResult}
     */
    private function run(string $class): array
    {
        $name = class_basename($class);

        try {
            $check = $this->container->make($class);

            if (! $check instanceof HealthCheck) {
                throw new LogicException("{$class} is not a health check.");
            }

            $name = $check->name();

            return [$name, $check->run()];
        } catch (Throwable) {
            return [$name, HealthResult::fail('The check ended with an error.')];
        }
    }
}
