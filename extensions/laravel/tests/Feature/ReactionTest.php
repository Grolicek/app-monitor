<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use Monitor\Laravel\Reactions\Events\ProblemOpened;
use Monitor\Laravel\Reactions\Events\ProblemReopened;
use Monitor\Laravel\Reactions\Events\ProblemResolved;
use Monitor\Laravel\Reactions\Events\ProblemWorsened;

beforeEach(function (): void {
    $this->restart(['monitor.reactions' => ['secret' => 'a-long-webhook-secret']]);
});

function notice(string $event = 'opened'): string
{
    return json_encode([
        'event' => $event,
        'problem' => ['id' => 7, 'title' => 'Queue default does not move', 'kind' => 'stuck_queue', 'severity' => 'critical', 'state' => 'open', 'occurrences' => 3, 'url' => 'https://monitor.example.com/p/7'],
        'place' => ['project' => 'Shop', 'environment' => 'production', 'service' => null],
    ]);
}

function deliver(object $test, string $body, ?int $timestamp = null, string $secret = 'a-long-webhook-secret'): TestResponse
{
    $timestamp ??= time();

    return $test->call('POST', '/monitor/webhook', server: [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_MONITOR_TIMESTAMP' => (string) $timestamp,
        'HTTP_X_MONITOR_SIGNATURE' => hash_hmac('sha256', "{$timestamp}.{$body}", $secret),
    ], content: $body);
}

it('turns a webhook into an event of the application', function (string $event, string $class): void {
    $received = [];
    Event::listen($class, function (object $event) use (&$received): void {
        $received[] = $event;
    });
    deliver($this, notice($event))->assertNoContent();

    expect($received)->toHaveCount(1)
        ->and($received[0]->problem->id)->toBe(7)
        ->and($received[0]->problem->kind)->toBe('stuck_queue')
        ->and($received[0]->problem->isCritical())->toBeTrue()
        ->and($received[0]->place->project)->toBe('Shop')
        ->and($received[0]->place->service)->toBeNull();
})->with([
    ['opened', ProblemOpened::class],
    ['worsened', ProblemWorsened::class],
    ['reopened', ProblemReopened::class],
    ['resolved', ProblemResolved::class],
]);

it('reads the body the server sends', function (): void {
    $received = [];
    Event::listen(ProblemWorsened::class, function (ProblemWorsened $event) use (&$received): void {
        $received[] = $event;
    });

    deliver($this, (string) file_get_contents(__DIR__.'/../Fixtures/webhook.json'))->assertNoContent();

    expect($received)->toHaveCount(1)
        ->and(get_object_vars($received[0]->problem))->toBe([
            'id' => 7,
            'title' => 'The queue redis:default does not move',
            'kind' => 'stuck_queue',
            'severity' => 'critical',
            'state' => 'acknowledged',
            'occurrences' => 3,
            'url' => 'https://monitor.example.com/acme/problems/7',
        ])
        ->and(get_object_vars($received[0]->place))->toBe(['project' => 'Shop', 'environment' => 'Production', 'service' => 'Worker']);
});

it('refuses a wrong signature and an old message', function (): void {
    Event::fake([ProblemOpened::class]);

    deliver($this, notice(), secret: 'another-secret')->assertForbidden();
    deliver($this, notice(), time() - 301)->assertForbidden();
    deliver($this, notice(), time() + 310)->assertForbidden();
    $this->postJson('/monitor/webhook', [])->assertForbidden();

    Event::assertNotDispatched(ProblemOpened::class);
});

it('acts on a repeated message only once', function (): void {
    Event::fake([ProblemOpened::class]);
    $timestamp = time();

    deliver($this, notice(), $timestamp)->assertNoContent();
    deliver($this, notice(), $timestamp)->assertNoContent();

    Event::assertDispatchedTimes(ProblemOpened::class, 1);
});

it('accepts the message again after a listener failed', function (): void {
    $calls = 0;
    Event::listen(ProblemOpened::class, function () use (&$calls): void {
        $calls++;

        if ($calls === 1) {
            throw new RuntimeException('Not ready');
        }
    });
    $timestamp = time();

    deliver($this, notice(), $timestamp)->assertStatus(500);
    deliver($this, notice(), $timestamp)->assertNoContent();

    expect($calls)->toBe(2);
});

it('ignores other events and broken bodies', function (string $body): void {
    deliver($this, $body)->assertNoContent();
})->with(['{"event":"digest","problem":null}', 'not json', '[]', '{"event":"opened","problem":{"id":"7"}}']);

it('has no address without a secret', function (): void {
    $this->restart();

    deliver($this, notice())->assertNotFound();
});
