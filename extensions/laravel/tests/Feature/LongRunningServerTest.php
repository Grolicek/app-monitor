<?php

declare(strict_types=1);

use Illuminate\Container\Container;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Http\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Queue\Queue;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Route;
use Monitor\Laravel\Facades\Monitor;
use Monitor\Laravel\Recording\JobRecorder;
use Monitor\Laravel\Recording\Recorder;
use Monitor\Laravel\Tests\Fixtures\SendInvoice;

beforeEach(function (): void {
    Queue::createPayloadUsing(null);
    $this->restart(isWeb: true);
    Route::get('/calm', function (): string {
        app('queue')->connection('null')->push(new SendInvoice);
        Monitor::event('order.paid');

        return 'ok';
    });
    Route::get('/orders', function (): string {
        app('queue')->connection('null')->push(new SendInvoice);
        Monitor::heartbeat('importer');
        Monitor::event('order.paid');
        report(new DomainException('Order 5 has no customer'));

        return 'ok';
    });
    config(['queue.connections.null' => ['driver' => 'null']]);
    $this->app->make(Kernel::class);
});

/**
 * Handles requests the way Octane does, each in a copy of the application that was started once.
 */
function serve(Application $base, int $requests, string $path = '/orders'): void
{
    for ($number = 0; $number < $requests; $number++) {
        $sandbox = clone $base;
        $sandbox->instance('app', $sandbox);
        $sandbox->instance(Container::class, $sandbox);
        Container::setInstance($sandbox);
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication($sandbox);

        $kernel = $sandbox->make(Kernel::class);
        $kernel->setApplication($sandbox);
        $sandbox->make('router')->setContainer($sandbox);
        $request = Request::create($path);
        $kernel->terminate($request, $kernel->handle($request));
    }

    Container::setInstance($base);
    Facade::clearResolvedInstances();
    Facade::setFacadeApplication($base);
}

/** @return array<string, int> */
function registrations(Application $base): array
{
    $sizeOf = static fn (object $owner, string $property): int => count((new ReflectionProperty($owner, $property))->getValue($owner));
    $events = $base->make('events');
    $payloadCallbacks = (new ReflectionProperty(Queue::class, 'createPayloadCallbacks'))->getValue();

    return [
        'all payload callbacks' => count($payloadCallbacks),
        'own payload callbacks' => count(array_filter($payloadCallbacks, static fn (Closure $callback): bool => array_key_exists(JobRecorder::TRACE_KEY, $callback('null', 'default', [])))),
        'request handlers' => $sizeOf($base->make(Kernel::class), 'requestLifecycleDurationHandlers'),
        'log listeners' => count($events->getListeners(MessageLogged::class)),
        'request listeners' => count($events->getListeners(RequestHandled::class)),
        'terminating callbacks' => $sizeOf($base, 'terminatingCallbacks'),
        'waiting records' => $sizeOf($base->make(Recorder::class), 'records'),
        'record callbacks' => $sizeOf($base->make(Recorder::class), 'callbacks'),
    ];
}

it('registers everything once, no matter how many requests follow', function (): void {
    serve($this->app, 1);
    $afterFirst = registrations($this->app);
    serve($this->app, 50);

    expect(registrations($this->app))->toBe($afterFirst)
        ->and($afterFirst['own payload callbacks'])->toBe(1)
        ->and($this->delivery()->records('request'))->toHaveCount(51)
        ->and($this->delivery()->records('exception'))->toHaveCount(51);
});

it('keeps its memory while requests go on', function (): void {
    serve($this->app, 20, '/calm');
    $this->delivery()->messages = [];
    gc_collect_cycles();
    $before = memory_get_usage();
    serve($this->app, 200, '/calm');
    $this->delivery()->messages = [];
    gc_collect_cycles();

    expect(memory_get_usage() - $before)->toBeLessThan(200_000);
});
it('gives every request its own trace and passes it to its jobs', function (): void {
    serve($this->app, 3);
    $traces = array_column($this->delivery()->records('request'), 'trace_id');

    expect(array_unique($traces))->toHaveCount(3)
        ->and(array_column($this->delivery()->records('exception'), 'trace_id'))->toBe($traces);
});

it('remembers a heartbeat between the requests', function (): void {
    serve($this->app, 5);

    expect($this->delivery()->records('monitor-heartbeat'))->toHaveCount(1);
});

it('measures the memory of each request alone', function (): void {
    $big = str_repeat('x', 60_000_000);
    unset($big);
    serve($this->app, 2);
    [, $second] = $this->delivery()->records('request');

    expect($second['peak_memory_usage'])->toBeLessThan(memory_get_usage(true) + 30_000_000);
});
