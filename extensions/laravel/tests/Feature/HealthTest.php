<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Cache;
use Monitor\Laravel\Health\Checks\CacheCheck;
use Monitor\Laravel\Health\Checks\DatabaseCheck;
use Monitor\Laravel\Health\Checks\SchedulerCheck;
use Monitor\Laravel\Tests\Fixtures\BrokenCheck;

function healthSettings(array $checks, string $token = ''): array
{
    return ['monitor.health' => ['checks' => $checks, 'token' => $token]];
}

it('reports the checks to its own host', function (): void {
    $this->restart(healthSettings([DatabaseCheck::class, CacheCheck::class, SchedulerCheck::class]));
    Cache::put('monitor:beat', time());

    $this->get('/healthz')
        ->assertOk()
        ->assertHeader('Content-Type', 'application/health+json')
        ->assertJsonPath('status', 'pass')
        ->assertJsonPath('releaseId', 'v1')
        ->assertJsonPath('checks.database:responseTime.0.status', 'pass')
        ->assertJsonPath('checks.scheduler:lastRun.0.observedUnit', 's');
});

it('fails without telling why to the outside and remembers the result', function (): void {
    $this->restart(healthSettings([BrokenCheck::class]));
    BrokenCheck::$runs = 0;

    $this->get('/healthz')->assertStatus(503)->assertDontSee('hunter2')->assertJsonPath('status', 'fail');
    $this->get('/healthz')->assertStatus(503);

    expect(BrokenCheck::$runs)->toBe(1);
});

it('hides from other hosts and from a proxy on the same host', function (): void {
    $this->call('GET', '/healthz', server: ['REMOTE_ADDR' => '203.0.113.5'])->assertNotFound();
    $this->get('/healthz', ['X-Forwarded-For' => '203.0.113.5'])->assertNotFound();
});

it('asks for the token everywhere once it is set', function (): void {
    $this->restart(healthSettings([CacheCheck::class], 'health-token'));

    $this->get('/healthz')->assertNotFound();
    $this->withToken('wrong')->get('/healthz')->assertNotFound();
    $this->withToken('health-token')->call('GET', '/healthz', server: ['REMOTE_ADDR' => '203.0.113.5', 'HTTP_AUTHORIZATION' => 'Bearer health-token'])->assertOk();
});

it('warns while the scheduler has not run and fails when it stopped', function (): void {
    $check = app(SchedulerCheck::class);
    expect($check->run()->status->value)->toBe('warn');

    Cache::put('monitor:beat', time() - 600);
    expect($check->run()->status->value)->toBe('fail');
});
