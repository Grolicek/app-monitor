<?php

declare(strict_types=1);

use App\Core\Enums\MemberRole;
use App\Modules\SelfCheck\SchedulerPulse;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Api\Office;

beforeEach(function () {
    $this->travelTo('2026-05-05 10:30:00');
    config(['app.debug' => false, 'queue.default' => 'database']);
    app(SchedulerPulse::class)->beat();
    $this->job = fn (int $secondsOld, array $values = []) => DB::table('jobs')->insert([
        'queue' => 'default', 'payload' => '{}', 'attempts' => 0,
        'available_at' => now()->timestamp - $secondsOld, 'created_at' => now()->timestamp - $secondsOld, ...$values,
    ]);
    $this->report = fn (array $server = [], array $headers = []) => $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9', ...$server])->getJson('/healthz', $headers);
});

it('tells an owner what is wrong with the monitor', function () {
    $office = Office::open();
    $office->workspace->channels()->create(['type' => 'webhook', 'name' => 'Hook', 'config' => []]);
    $this->actingAs($office->user);
    $findings = fn (): array => $this->getJson($office->url('health'))->assertOk()->json('data.findings');

    expect($findings())->toBe([]);

    config(['app.debug' => true]);
    expect($findings())->toBe([]);

    $this->app->detectEnvironment(fn () => 'production');
    $office->workspace->channels()->update(['is_enabled' => false]);
    ($this->job)(301);
    $this->travel(181)->seconds();

    expect($findings())->toBe([
        ['key' => 'scheduler', 'since' => '2026-05-05T10:30:00Z'],
        ['key' => 'queue', 'since' => '2026-05-05T10:24:59Z'],
        ['key' => 'debug', 'since' => null],
        ['key' => 'channel', 'since' => null],
    ]);
});

it('takes neither a running nor a delayed nor a young job for a stuck queue', function () {
    $office = Office::open();
    $this->actingAs($office->user);
    ($this->job)(4000, ['reserved_at' => now()->timestamp]);
    ($this->job)(4000, ['available_at' => now()->timestamp + 60]);
    ($this->job)(4000, ['available_at' => now()->timestamp - 10]);
    ($this->job)(299);

    expect($this->getJson($office->url('health'))->json('data.findings.*.key'))->toBe(['channel']);
});

it('keeps the state of the monitor from everybody but owners', function () {
    $office = Office::open();

    $this->actingAs($office->member(MemberRole::Member))->getJson($office->url('health'))->assertForbidden();
});

it('notices a scheduler that never ran and hears it every minute', function () {
    $office = Office::open();
    $this->actingAs($office->user);
    cache()->flush();
    expect($this->getJson($office->url('health'))->json('data.findings.0'))->toBe(['key' => 'scheduler', 'since' => null]);

    $beat = collect(app(Schedule::class)->events())->sole(fn ($event) => $event->description === 'self-check:beat');
    $beat->run(app());

    expect($beat->expression)->toBe('* * * * *')
        ->and($this->getJson($office->url('health'))->json('data.findings.*.key'))->toBe(['channel']);
});

it('is ready while the database answers', function () {
    $this->get('/readyz')->assertOk()->assertExactJson(['status' => 'pass'])->assertHeader('Content-Type', 'application/health+json');

    DB::shouldReceive('select')->andThrow(new RuntimeException('Connection refused by db.internal'));

    $this->get('/readyz')->assertStatus(503)->assertExactJson(['status' => 'fail']);
    ($this->report)()->assertStatus(503)->assertExactJson(['status' => 'fail']);
});

it('shows strangers only the overall status', function () {
    ($this->report)()->assertOk()->assertExactJson(['status' => 'pass'])->assertHeader('Content-Type', 'application/health+json');

    $this->travel(4)->minutes();

    ($this->report)()->assertStatus(503)->assertExactJson(['status' => 'fail']);
});

it('shows the details to the own host and with the token', function () {
    config(['monitor.health.token' => 'a-long-health-token']);
    ($this->job)(30);

    foreach (['127.0.0.1', '::1'] as $address) {
        ($this->report)(['REMOTE_ADDR' => $address])
            ->assertOk()
            ->assertJsonPath('checks.queue:oldestJob.0.observedValue', 30)
            ->assertJsonPath('checks.scheduler:lastRun.0.status', 'pass');
    }

    ($this->report)(headers: ['Authorization' => 'Bearer a-long-health-token'])->assertJsonCount(4, 'checks');
    ($this->report)(headers: ['Authorization' => 'Bearer wrong'])->assertJsonMissingPath('checks');
});

it('does not trust a proxy on the own host', function () {
    foreach (['X-Forwarded-For' => '198.51.100.7', 'Forwarded' => 'for=198.51.100.7', 'X-Real-IP' => '198.51.100.7'] as $name => $value) {
        ($this->report)(['REMOTE_ADDR' => '127.0.0.1'], [$name => $value])->assertJsonMissingPath('checks');
    }
});

it('accepts no empty token when none is set', function () {
    config(['monitor.health.token' => null]);

    ($this->report)(headers: ['Authorization' => 'Bearer '])->assertJsonMissingPath('checks');
});
