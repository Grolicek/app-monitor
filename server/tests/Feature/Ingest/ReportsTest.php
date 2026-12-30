<?php

declare(strict_types=1);

use App\Core\Enums\ServiceStatus;
use App\Models\Queue;
use App\Models\QueueSample;
use App\Models\Service;
use Tests\Feature\Ingest\Machine;

beforeEach(function (): void {
    $this->machine = Machine::create($this);
    $this->freezeSecond();
    $this->heartbeat = fn (array $body) => $this->machine->post('/api/v1/ingest/heartbeat', $body);
    $this->health = fn (array $body) => $this->machine->post('/api/v1/ingest/health', $body);
    $this->queues = fn (array $body) => $this->machine->post('/api/v1/ingest/queues', $body);
});

it('creates a service with its first heartbeat and updates it afterwards', function (): void {
    ($this->heartbeat)(['service' => 'Mail Worker', 'kind' => 'worker', 'expectedEverySeconds' => 60, 'release' => '1.0'])->assertAccepted();
    $this->travel(60)->seconds();
    ($this->heartbeat)(['service' => 'mail worker'])->assertAccepted();

    expect(Service::query()->sole())
        ->name->toBe('Mail Worker')->slug->toBe('mail-worker')->kind->toBe('worker')->release->toBe('1.0')
        ->expected_every_seconds->toBe(60)->status->toBe(ServiceStatus::Ok)
        ->and(Service::query()->sole()->last_seen_at->equalTo(now()))->toBeTrue()
        ->and(Service::query()->sole()->status_since->equalTo(now()->subSeconds(60)))->toBeTrue();
});

it('takes the status and the summary of a heartbeat', function (): void {
    ($this->heartbeat)(['service' => 'sync', 'status' => 'critical', 'summary' => 'password=hunter2 refused'])->assertAccepted();

    expect(Service::query()->sole())->status->toBe(ServiceStatus::Critical)
        ->health->toBe([['name' => 'heartbeat', 'value' => null, 'output' => 'password=[redacted] refused', 'status' => 'critical']]);

    ($this->heartbeat)(['service' => 'sync'])->assertAccepted();

    expect(Service::query()->sole())->status->toBe(ServiceStatus::Ok)->health->toBeNull();
});

it('refuses heartbeats without a usable service or status', function (array $body, string $field): void {
    ($this->heartbeat)($body)->assertUnprocessable()->assertJsonValidationErrors($field);

    expect(Service::query()->count())->toBe(0);
})->with([
    [[], 'service'],
    [['service' => ['a']], 'service'],
    [['service' => "  \0 "], 'service'],
    [['service' => 'a', 'status' => 'great'], 'status'],
]);

it('derives the status of a health report', function (array $body, ServiceStatus $status): void {
    ($this->health)(['service' => 'api', ...$body])->assertAccepted();

    expect(Service::query()->sole()->status)->toBe($status);
})->with([
    'pass' => [['httpStatus' => 200, 'report' => ['status' => 'pass']], ServiceStatus::Ok],
    'warn' => [['httpStatus' => 200, 'report' => ['status' => 'warn']], ServiceStatus::Warning],
    'fail' => [['httpStatus' => 503, 'report' => ['status' => 'fail']], ServiceStatus::Critical],
    'pass with an error code' => [['httpStatus' => 500, 'report' => ['status' => 'pass']], ServiceStatus::Critical],
    'no answer' => [['httpStatus' => null, 'report' => null, 'error' => 'timeout'], ServiceStatus::Critical],
    'unknown word' => [['httpStatus' => 200, 'report' => ['status' => 'maybe']], ServiceStatus::Unknown],
]);

it('stores the checks of a health report', function (): void {
    ($this->health)(['service' => 'api', 'httpStatus' => 200, 'report' => [
        'status' => 'warn',
        'releaseId' => 'abc',
        'checks' => [
            'database:latency' => [['status' => 'pass', 'observedValue' => 12, 'observedUnit' => 'ms']],
            'disk' => ['status' => 'warn', 'observedValue' => true, 'output' => 'token: abc123 nearly full'],
            'broken' => 'x',
        ],
    ]])->assertAccepted();

    expect(Service::query()->sole())->release->toBe('abc')->health->toEqual([
        ['name' => 'database:latency', 'status' => 'ok', 'value' => '12 ms', 'output' => null],
        ['name' => 'disk', 'status' => 'warning', 'value' => 'true', 'output' => 'token: [redacted] nearly full'],
    ]);
});

it('keeps the last contact and the start of an outage while a service does not answer', function (): void {
    ($this->health)(['service' => 'api', 'httpStatus' => 200, 'report' => ['status' => 'pass']])->assertAccepted();
    $seenAt = now();

    foreach ([1, 2] as $attempt) {
        $this->travel(60)->seconds();
        ($this->health)(['service' => 'api', 'report' => null, 'error' => 'connection refused'])->assertAccepted();
    }

    $service = Service::query()->sole();

    expect($service->last_seen_at->equalTo($seenAt))->toBeTrue()
        ->and($service->status_since->equalTo($seenAt->addSeconds(60)))->toBeTrue()
        ->and($service->health[0])->toMatchArray(['name' => 'response', 'status' => 'critical', 'output' => 'connection refused']);
});

it('does not let a plain heartbeat hide a failing health report', function (): void {
    ($this->health)(['service' => 'api', 'httpStatus' => 503, 'report' => ['status' => 'fail', 'checks' => ['db' => [['status' => 'fail']]]]])->assertAccepted();
    ($this->heartbeat)(['service' => 'api'])->assertAccepted();

    expect(Service::query()->sole())->status->toBe(ServiceStatus::Critical)->health->toHaveCount(1);
});

it('bounds the checks of a hostile report', function (): void {
    $checks = array_fill_keys(array_map(fn (int $i): string => "check{$i}", range(1, 5000)), [['status' => 'pass']]);
    ($this->health)(['service' => 'api', 'httpStatus' => 200, 'report' => ['status' => 'pass', 'checks' => $checks]])->assertAccepted();
    ($this->health)(['service' => 'api'])->assertUnprocessable();

    expect(Service::query()->sole()->health)->toHaveCount(50);
});

it('caps the number of services', function (): void {
    Service::query()->insert(array_map(fn (int $i): array => [
        'environment_id' => $this->machine->environment->id, 'name' => "s{$i}", 'slug' => "s{$i}",
    ], range(1, 200)));

    ($this->heartbeat)(['service' => 'one more'])->assertUnprocessable();
    ($this->heartbeat)(['service' => 's5'])->assertAccepted();

    expect(Service::query()->count())->toBe(200);
});

it('saves queue sizes, samples and worker heartbeats', function (): void {
    $body = [
        'measuredAt' => now()->toIso8601String(),
        'queues' => [['connection' => 'redis', 'name' => 'default', 'waiting' => 7, 'delayed' => 1, 'reserved' => 2, 'oldestDueSeconds' => 400]],
        'heartbeats' => [['connection' => 'redis', 'name' => 'default', 'at' => now()->subSeconds(5)->toIso8601String()], ['connection' => 'redis', 'name' => 'mail', 'at' => now()->toIso8601String()]],
    ];

    ($this->queues)($body)->assertAccepted()->assertJson(['accepted' => 2]);
    ($this->queues)($body)->assertAccepted();

    $queue = Queue::query()->where('name', 'default')->sole();

    expect($queue)->waiting->toBe(7)->delayed->toBe(1)->reserved->toBe(2)->oldest_due_seconds->toBe(400)
        ->and($queue->measured_at->equalTo(now()))->toBeTrue()
        ->and($queue->last_heartbeat_at->equalTo(now()->subSeconds(5)))->toBeTrue()
        ->and(Queue::query()->where('name', 'mail')->sole()->measured_at)->toBeNull()
        ->and(QueueSample::query()->count())->toBe(1);
});

it('ignores a late measurement for the current size', function (): void {
    $measure = fn (string $at, int $waiting) => ($this->queues)(['measuredAt' => $at, 'queues' => [['connection' => 'redis', 'name' => 'default', 'waiting' => $waiting]]]);
    $measure(now()->toIso8601String(), 2)->assertAccepted();
    $measure(now()->subMinute()->toIso8601String(), 90)->assertAccepted();

    expect(Queue::query()->sole()->waiting)->toBe(2)->and(QueueSample::query()->count())->toBe(2);
});

it('survives hostile queue reports', function (): void {
    ($this->queues)([])->assertUnprocessable();
    ($this->queues)(['measuredAt' => 'tomorrow', 'queues' => []])->assertUnprocessable();
    ($this->queues)(['queues' => [1, [], ['connection' => 'a'], ['connection' => 'a', 'name' => 'b', 'waiting' => -5, 'delayed' => 1e30, 'reserved' => 'x']]])->assertAccepted()->assertJson(['accepted' => 1]);
    ($this->queues)(['queues' => array_map(fn (int $i): array => ['connection' => 'a', 'name' => "q{$i}"], range(1, 1000))])->assertAccepted();
    ($this->queues)(['queues' => array_map(fn (int $i): array => ['connection' => 'z', 'name' => "q{$i}"], range(1, 1000))])->assertAccepted()->assertJson(['accepted' => 0]);

    expect(Queue::query()->where('name', 'b')->sole())->waiting->toBe(0)->delayed->toBe(2_147_483_647)->reserved->toBe(0)
        ->and(Queue::query()->count())->toBe(300);
});
