<?php

declare(strict_types=1);

use App\Core\Contracts\EventStore;
use App\Core\Data\IncomingEvent;
use App\Core\Enums\EventType;
use App\Core\Metrics\Histogram;
use App\Models\Environment;
use App\Models\Event;
use App\Models\MetricBucket;
use App\Models\Queue;
use App\Models\QueueSample;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Ingest\Machine;

function incoming(array $overrides = []): IncomingEvent
{
    return new IncomingEvent(...[
        'type' => EventType::Request,
        'occurredAt' => CarbonImmutable::parse('2026-01-02 10:30:15.123456', 'UTC'),
        'groupKey' => 'orders',
        'name' => 'GET /orders',
        'statusCode' => 200,
        'durationMicroseconds' => 100_000,
        ...$overrides,
    ]);
}

beforeEach(function (): void {
    $this->environment = Environment::factory()->create();
    $this->store = app(EventStore::class);
});

it('writes a batch with one statement for its events and one for its buckets', function (): void {
    DB::enableQueryLog();
    $this->store->append($this->environment, array_fill(0, 500, incoming()));

    expect(DB::getQueryLog())->toHaveCount(2)
        ->and(Event::query()->count())->toBe(500)
        ->and(Event::query()->first()->occurred_at->format('Y-m-d H:i:s.u'))->toBe('2026-01-02 10:30:15.123456');
});

it('adds batches up in minute and hour buckets for the group and the total', function (): void {
    $this->store->append($this->environment, [incoming(), incoming(['durationMicroseconds' => 900_000, 'statusCode' => 500])]);
    $this->store->append($this->environment, [
        incoming(),
        incoming(['groupKey' => 'home', 'name' => 'GET /', 'durationMicroseconds' => null]),
        incoming(['occurredAt' => CarbonImmutable::parse('2026-01-02 10:31:00', 'UTC')]),
    ]);

    $bucket = fn (string $resolution, string $group, string $at): MetricBucket => MetricBucket::query()
        ->where(['resolution' => $resolution, 'group_hash' => $group === '' ? '' : hash('xxh128', $group), 'starts_at' => $at])
        ->sole();

    expect($bucket('minute', 'orders', '2026-01-02 10:30:00+00'))->count->toBe(3)->failures->toBe(1)->duration_sum_us->toBe(1_100_000)->name->toBe('GET /orders')
        ->and($bucket('minute', 'orders', '2026-01-02 10:31:00+00')->count)->toBe(1)
        ->and($bucket('minute', '', '2026-01-02 10:30:00+00'))->count->toBe(4)->name->toBe('')
        ->and($bucket('hour', '', '2026-01-02 10:00:00+00'))->count->toBe(5)->failures->toBe(1)
        ->and(array_sum($bucket('hour', '', '2026-01-02 10:00:00+00')->histogram))->toBe(4)
        ->and(Histogram::percentile($bucket('hour', 'orders', '2026-01-02 10:00:00+00')->histogram, 95))->toEqualWithDelta(900_000, 45_000);
});

it('counts failures by the rules of each type', function (EventType $type, ?string $status, ?int $code, int $failures): void {
    $this->store->append($this->environment, [incoming(['type' => $type, 'status' => $status, 'statusCode' => $code])]);

    expect(MetricBucket::query()->pluck('failures')->unique()->all())->toBe([$failures]);
})->with([
    [EventType::Request, null, 499, 0],
    [EventType::Request, null, 503, 1],
    [EventType::JobAttempt, 'released', null, 0],
    [EventType::JobAttempt, 'failed', null, 1],
    [EventType::ScheduledTask, 'skipped', null, 0],
    [EventType::ScheduledTask, 'failed', null, 1],
]);

it('stores nothing for an empty batch', function (): void {
    expect($this->store->append($this->environment, []))->toBe(0);
});

it('keeps separate environments apart and pages through events', function (): void {
    $other = Environment::factory()->create();
    $this->store->append($other, [incoming()]);
    $this->store->append($this->environment, [incoming(['name' => 'a']), incoming(['name' => 'b', 'groupKey' => 'b']), incoming(['name' => 'c', 'type' => EventType::Log])]);

    $names = fn (array $events): array => array_map(fn (Event $event): string => $event->name, $events);
    $latest = $this->store->latest($this->environment);

    expect($names($latest))->toBe(['c', 'b', 'a'])
        ->and($names($this->store->latest($this->environment, beforeId: $latest[0]->id, limit: 1)))->toBe(['b'])
        ->and($names($this->store->latest($this->environment, EventType::Log)))->toBe(['c'])
        ->and($names($this->store->latest($this->environment, groupHash: hash('xxh128', 'b'))))->toBe(['b']);
});

it('bounds the number of groups of one batch without losing the total', function (): void {
    $events = array_map(fn (int $i): IncomingEvent => incoming(['groupKey' => "g{$i}"]), range(1, 2500));
    $this->store->append($this->environment, $events);

    expect(MetricBucket::query()->where('resolution', 'hour')->count())->toBe(2001)
        ->and(MetricBucket::query()->where(['resolution' => 'hour', 'group_hash' => ''])->value('count'))->toBe(2500);
});

it('deletes data past its retention', function (): void {
    $this->travelTo('2026-06-15 12:00:00');
    $at = fn (string $age): array => ['occurredAt' => CarbonImmutable::parse($age)];

    $this->store->append($this->environment, [incoming($at('-15 days')), incoming($at('-3 days')), incoming($at('-1 hour')), incoming($at('-400 days'))]);
    $queue = Queue::query()->create(['environment_id' => $this->environment->id, 'connection' => 'redis', 'name' => 'default']);

    foreach (['-15 days', '-1 day'] as $age) {
        QueueSample::query()->create(['queue_id' => $queue->id, 'waiting' => 1, 'oldest_due_seconds' => 0, 'measured_at' => CarbonImmutable::parse($age)]);
    }

    $this->artisan('monitor:prune')->assertSuccessful();

    expect(Event::query()->count())->toBe(2)
        ->and(MetricBucket::query()->where(['resolution' => 'minute', 'group_hash' => ''])->count())->toBe(1)
        ->and(MetricBucket::query()->where(['resolution' => 'hour', 'group_hash' => ''])->count())->toBe(3)
        ->and(QueueSample::query()->count())->toBe(1);
});

it('deletes in batches until nothing is left', function (): void {
    $this->store->append($this->environment, array_fill(0, 5001, incoming()));

    expect($this->store->prune(CarbonImmutable::parse('2026-01-03')))->toBe(5001)->and(Event::query()->count())->toBe(0);
});

it('runs the retention every hour', function (): void {
    $this->artisan('schedule:list')->expectsOutputToContain('monitor:prune');
});

it('counts failures of delivered records', function (): void {
    $machine = Machine::create($this);
    $machine->sendRecords([
        Machine::record('job-attempt', ['status' => 'released']),
        Machine::record('job-attempt', ['status' => 'failed']),
        Machine::record('request', ['status_code' => 500]),
    ])->assertAccepted();

    $failures = MetricBucket::query()->where(['resolution' => 'hour', 'group_hash' => ''])->get()->groupBy(fn (MetricBucket $b): string => $b->type->value)->map->sum('failures');

    expect($failures->all())->toEqual(['job_attempt' => 1, 'request' => 1]);
});
