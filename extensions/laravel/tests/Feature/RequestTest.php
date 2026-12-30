<?php

declare(strict_types=1);

use Illuminate\Queue\NullQueue;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Monitor\Laravel\Facades\Monitor;
use Monitor\Laravel\Tests\Fixtures\SendInvoice;

beforeEach(function (): void {
    $this->restart(isWeb: true);
    Route::get('/orders/{order}', fn (string $order): string => "Order {$order}")->name('orders.show');
    Route::get('/broken/{token}', fn () => throw new DomainException('Order 5 has no customer'));
    Route::get('/up', fn (): string => 'ok');
});

it('sends one record after the response', function (): void {
    $this->get('/orders/5?secret=1')->assertOk();

    expect($this->delivery()->messages)->toHaveCount(1);
    [$record] = $this->delivery()->records('request');

    expect($record)->toMatchArray([
        'v' => 1,
        'deploy' => 'v1',
        'method' => 'GET',
        'route_methods' => ['GET', 'HEAD'],
        'route_path' => '/orders/{order}',
        'route_name' => 'orders.show',
        'url' => 'http://localhost/orders/5',
        'status_code' => 200,
        'response_size' => 7,
        'exceptions' => 0,
        '_group' => hash('xxh128', 'GET|HEAD,,/orders/{order}'),
    ])->and($record['duration'])->toBeInt()->toBeGreaterThan(0)
        ->and($record['trace_id'])->toMatch('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/');
});

it('ties an exception to its request and hides secrets of the path', function (): void {
    $this->get('/broken/very-secret-value')->assertStatus(500);

    [$exception] = $this->delivery()->records('exception');
    [$request] = $this->delivery()->records('request');
    $trace = json_decode($exception['trace'], true);

    expect($exception)->toMatchArray([
        'class' => DomainException::class,
        'message' => 'Order 5 has no customer',
        'execution_source' => 'request',
        'execution_preview' => 'GET /broken/*',
        'handled' => false,
        'trace_id' => $request['trace_id'],
    ])->and($trace[0]['source'])->toBe('')
        ->and($request)->toMatchArray(['status_code' => 500, 'exceptions' => 1, 'exception_preview' => 'Order 5 has no customer'])
        ->and(json_encode($this->delivery()->messages))->not->toContain('very-secret-value');
});

it('starts every request with a clean state', function (): void {
    $this->get('/broken/1');
    $this->get('/orders/5');
    [$first, $second] = $this->delivery()->records('request');

    expect($second['exceptions'])->toBe(0)
        ->and($second['exception_preview'])->toBe('')
        ->and($second['trace_id'])->not->toBe($first['trace_id']);
});

it('leaves out ignored paths and exceptions', function (): void {
    Monitor::ignore('/orders/*', DomainException::class);
    $this->get('/up');
    $this->get('/orders/5');
    $this->get('/broken/1');

    expect($this->delivery()->records())->toHaveCount(1)
        ->and($this->delivery()->records('request')[0]['route_path'])->toBe('/broken/{token}');
});

it('marks a reported exception as handled', function (): void {
    Route::get('/handled', function (): string {
        report(new DomainException('Not that bad'));

        return 'ok';
    });
    $this->get('/handled')->assertOk();

    expect($this->delivery()->records('exception')[0]['handled'])->toBeTrue();
});

it('sends warnings of the log but nothing below and no exception twice', function (): void {
    Route::get('/log', function (): string {
        Log::info('Nothing to see');
        Log::warning('Stock is low', ['sku' => 'A1']);
        report(new DomainException('Once'));

        return 'ok';
    });
    $this->get('/log');

    expect($this->delivery()->records('log'))->toHaveCount(1)
        ->and($this->delivery()->records('log')[0])->toMatchArray(['level' => 'warning', 'message' => 'Stock is low'])
        ->and($this->delivery()->records('exception'))->toHaveCount(1);
});

it('hands its trace to the jobs it starts', function (): void {
    $payload = null;
    Queue::connection('sync');
    Route::get('/job', function () use (&$payload): string {
        $queue = new class extends NullQueue
        {
            public function payload(): array
            {
                return json_decode($this->createPayload(new SendInvoice, 'default'), true);
            }
        };
        $queue->setContainer(app());
        $payload = $queue->payload();

        return 'ok';
    });
    $this->get('/job');

    expect($payload['monitorTraceId'])->toBe($this->delivery()->records('request')[0]['trace_id']);
});

it('answers normally while nobody listens', function (): void {
    $this->delivery()->isWorking = false;

    $this->get('/orders/5')->assertOk();
});

it('records nothing without a token', function (): void {
    $this->restart(['monitor.token' => ''], isWeb: true);
    Route::get('/orders/{order}', fn (): string => 'ok');
    Monitor::event('order.paid');
    Monitor::heartbeat('importer');
    $result = Monitor::measure('import', fn (): int => 5);
    $this->get('/orders/5')->assertOk();

    expect($result)->toBe(5)->and($this->delivery()->messages)->toBe([]);
});
