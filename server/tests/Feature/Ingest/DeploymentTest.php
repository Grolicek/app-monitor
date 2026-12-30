<?php

declare(strict_types=1);

use App\Core\Events\ReleaseDeployed;
use App\Models\Release;
use Illuminate\Support\Facades\Event;
use Tests\Feature\Ingest\Machine;

beforeEach(function (): void {
    $this->machine = Machine::create($this);
    $this->freezeSecond();
    Event::fake([ReleaseDeployed::class]);
    $this->deploy = fn (string $version, array $body = []) => $this->machine->post('/api/deployments', [
        'timestamp' => now()->format('Y-m-d H:i:s.u'), 'deploy' => $version, 'ref' => null, 'name' => null, 'url' => null, ...$body,
    ]);
});

it('records a deployment and opens the quiet period', function (): void {
    ($this->deploy)('v1', ['ref' => 'abc', 'name' => 'First', 'url' => 'https://git.test/v1'])->assertAccepted();
    $environment = $this->machine->environment->refresh();

    expect(Release::query()->sole())->version->toBe('v1')->reference->toBe('abc')->name->toBe('First')->url->toBe('https://git.test/v1')
        ->and($environment->current_release)->toBe('v1')
        ->and($environment->quiet_until->equalTo(now()->addMinutes(5)))->toBeTrue();
    Event::assertDispatchedTimes(ReleaseDeployed::class, 1);
});

it('records the same deployment once', function (): void {
    ($this->deploy)('v1')->assertAccepted();
    ($this->deploy)('v1', ['name' => 'Later name'])->assertAccepted();

    expect(Release::query()->sole()->name)->toBe('Later name');
    Event::assertDispatchedTimes(ReleaseDeployed::class, 1);
});

it('counts the return to an earlier version as a deployment', function (): void {
    foreach (['v1', 'v2', 'v1'] as $version) {
        ($this->deploy)($version)->assertAccepted();
        $this->travel(10)->minutes();
    }

    expect($this->machine->environment->refresh()->current_release)->toBe('v1')->and(Release::query()->count())->toBe(2);
    Event::assertDispatchedTimes(ReleaseDeployed::class, 3);
});

it('keeps a longer quiet period that a person has set', function (): void {
    $this->machine->environment->update(['quiet_until' => now()->addHour()]);
    ($this->deploy)('v1')->assertAccepted();

    expect($this->machine->environment->refresh()->quiet_until->equalTo(now()->addHour()))->toBeTrue();
});

it('refuses a deployment without a version and drops an unsafe address', function (): void {
    $this->machine->post('/api/deployments', ['name' => 'x'])->assertUnprocessable()->assertJsonValidationErrors('deploy');
    ($this->deploy)('v1', ['url' => 'javascript:alert(1)', 'timestamp' => 'soon'])->assertAccepted();

    expect(Release::query()->sole()->url)->toBeNull();
});

it('notices a new version in records and ignores servers that still run the last one', function (): void {
    $this->machine->sendRecords([Machine::record('request', ['deploy' => 'v1'])])->assertAccepted();
    $this->travel(1)->minutes();
    $this->machine->sendRecords([Machine::record('request', ['deploy' => 'v2'])])->assertAccepted();
    $this->travel(1)->minutes();
    $this->machine->sendRecords([Machine::record('request', ['deploy' => 'v1']), Machine::record('request', ['deploy' => 'v2'])])->assertAccepted();

    expect($this->machine->environment->refresh()->current_release)->toBe('v2')->and(Release::query()->count())->toBe(2);
    Event::assertDispatchedTimes(ReleaseDeployed::class, 2);
});

it('bounds the releases that hostile records create', function (): void {
    $this->machine->sendRecords(array_map(fn (int $i): array => Machine::record('request', ['deploy' => "v{$i}"]), range(1, 50)))->assertAccepted();

    expect(Release::query()->count())->toBe(20);
});
