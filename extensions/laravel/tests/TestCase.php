<?php

declare(strict_types=1);

namespace Monitor\Laravel\Tests;

use Monitor\Laravel\MonitorServiceProvider;
use Monitor\Laravel\Sending\Delivery;
use Monitor\Laravel\Tests\Fixtures\MemoryDelivery;
use Orchestra\Testbench\TestCase as Testbench;

abstract class TestCase extends Testbench
{
    protected MemoryDelivery $delivery;

    /** @var array<string, mixed> */
    protected array $settings = [];

    protected bool $isWeb = false;

    protected function getPackageProviders($app): array
    {
        return [MonitorServiceProvider::class];
    }

    protected function resolveApplicationConfiguration($app): void
    {
        parent::resolveApplicationConfiguration($app);

        $app['config']->set([
            'monitor.token' => 'a-token-of-an-environment',
            'monitor.url' => 'https://monitor.example.com',
            'monitor.release' => 'v1',
            'cache.default' => 'array',
            'database.default' => 'testing',
            'queue.default' => 'database',
            ...$this->settings,
        ]);
        $app->instance(Delivery::class, $this->delivery ??= new MemoryDelivery);

        if ($this->isWeb) {
            (fn () => $this->isRunningInConsole = false)->call($app);
        }
    }

    /**
     * Start the application again, as a web server or with other settings.
     *
     * @param  array<string, mixed>  $settings
     */
    public function restart(array $settings = [], bool $isWeb = false): void
    {
        $this->settings = $settings;
        $this->isWeb = $isWeb;
        $this->delivery = new MemoryDelivery;
        $this->refreshApplication();
    }

    public function delivery(): MemoryDelivery
    {
        return $this->delivery;
    }
}
