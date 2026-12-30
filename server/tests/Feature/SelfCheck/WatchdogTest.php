<?php

declare(strict_types=1);

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

beforeEach(function () {
    Http::preventStrayRequests();
    $this->task = fn () => collect(app(Schedule::class)->events())->sole(fn ($event) => str_contains((string) $event->command, 'monitor:watchdog'));
});

it('calls the outside service every minute', function () {
    Http::fake(['watch.example.com/*' => Http::response('OK')]);
    config(['monitor.watchdog_url' => 'https://watch.example.com/ping/secret-key']);

    $this->artisan('monitor:watchdog')->assertSuccessful();

    Http::assertSent(fn (Request $request) => $request->method() === 'GET' && $request->url() === 'https://watch.example.com/ping/secret-key');
    expect(($this->task)()->expression)->toBe('* * * * *')->and(($this->task)()->filtersPass(app()))->toBeTrue();
});

it('does nothing without an address', function () {
    config(['monitor.watchdog_url' => null]);

    $this->artisan('monitor:watchdog')->assertSuccessful();

    Http::assertNothingSent();
    expect(($this->task)()->filtersPass(app()))->toBeFalse();
});

it('notes a failure without the secret address', function () {
    Log::spy();
    Http::fake(['watch.example.com/*' => Http::response('no', 500)]);
    config(['monitor.watchdog_url' => 'https://watch.example.com/ping/secret-key']);

    $this->artisan('monitor:watchdog')->doesntExpectOutputToContain('secret-key')->assertFailed();

    Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context) => ! str_contains($message.json_encode($context), 'secret-key'));
});
