<?php

declare(strict_types=1);

use App\Core\Enums\EventType;
use App\Models\Event;
use App\Models\MetricBucket;
use App\Models\ScheduledTask;
use Tests\Feature\Ingest\Machine;

beforeEach(function (): void {
    $this->machine = Machine::create($this);
    $this->send = fn (array $events) => $this->machine->post('/api/v1/ingest/events', ['events' => $events]);
});

it('stores a plain event', function (): void {
    $at = now()->subMinute()->startOfSecond();

    ($this->send)([[
        'type' => 'request', 'name' => 'GET /health', 'group' => 'health', 'statusCode' => 200, 'durationMs' => 12.345,
        'occurredAt' => $at->format('Y-m-d\TH:i:s.v\Z'), 'release' => '1.2', 'traceId' => 't1', 'host' => 'node-1', 'attributes' => ['plan' => 'free'],
    ]])->assertAccepted()->assertExactJson(['accepted' => 1]);

    $event = Event::query()->sole();

    expect($event)->type->toBe(EventType::Request)->group_hash->toBe(hash('xxh128', 'health'))->duration_us->toBe(12345)
        ->status_code->toBe(200)->release->toBe('1.2')->trace_id->toBe('t1')->host->toBe('node-1')->payload->toBe(['plan' => 'free'])
        ->and($event->occurred_at->equalTo($at))->toBeTrue()
        ->and(MetricBucket::query()->count())->toBe(4);
});

it('stores a batch with a key once and a batch without one every time', function (): void {
    $events = ['events' => [['type' => 'custom', 'name' => 'signup']]];

    foreach ([1, 0] as $accepted) {
        $this->machine->post('/api/v1/ingest/events', $events, headers: ['Idempotency-Key' => 'a'])->assertAccepted()->assertExactJson(['accepted' => $accepted]);
    }

    $this->machine->post('/api/v1/ingest/events', $events, headers: ['Idempotency-Key' => 'b'])->assertExactJson(['accepted' => 1]);
    ($this->send)($events['events'])->assertExactJson(['accepted' => 1]);
    ($this->send)($events['events'])->assertExactJson(['accepted' => 1]);

    expect(Event::query()->count())->toBe(4);
});

it('stores an exception with its trace', function (): void {
    ($this->send)([[
        'type' => 'exception', 'name' => 'ignored?', 'status' => 'unhandled',
        'exception' => ['class' => 'PaymentError', 'message' => 'Card of jan@example.com', 'file' => 'src/pay.js', 'line' => 5, 'trace' => [['file' => 'src/pay.js', 'line' => 5, 'function' => 'charge']]],
    ]])->assertAccepted();

    expect(Event::query()->sole()->payload)->toMatchArray(['exceptionClass' => 'PaymentError', 'message' => 'Card of [email]', 'file' => 'src/pay.js', 'line' => 5])
        ->trace->toBe([['code' => null, 'file' => 'src/pay.js:5', 'source' => 'charge', 'isApplication' => true]]);
});

it('cleans the attributes', function (): void {
    ($this->send)([[
        'type' => 'custom', 'name' => 'signup',
        'attributes' => [
            'apiKey' => 'abc', 'ip' => '1.2.3.4', 'headers' => ['a' => 1], 'user' => 'jan@example.com', 'passengers' => 4,
            'nested' => ['password' => 'x', 'note' => 'mail jan@example.com', 'deep' => ['deeper' => ['deepest' => 1]]],
        ],
    ]])->assertAccepted();

    $payload = Event::query()->sole()->payload;

    expect($payload)->toMatchArray(['apiKey' => '[redacted]', 'passengers' => 4])->not->toHaveKeys(['ip', 'headers'])
        ->and($payload['user'])->toMatch('/^[0-9a-f]{16}$/')
        ->and($payload['nested'])->toEqual(['password' => '[redacted]', 'note' => 'mail [email]', 'deep' => ['deeper' => null]]);
});

it('updates a task when a plain event carries its timing', function (): void {
    ($this->send)([['type' => 'scheduled_task', 'name' => 'cleanup', 'status' => 'failed', 'attributes' => ['cron' => '0 * * * *', 'timezone' => 'UTC']]])->assertAccepted();
    ($this->send)([['type' => 'scheduled_task', 'name' => 'no timing', 'status' => 'failed']])->assertAccepted()->assertJson(['accepted' => 1]);

    expect(ScheduledTask::query()->sole())->name->toBe('cleanup')->consecutive_failures->toBe(1);
});

it('skips broken events and refuses a body without events', function (): void {
    ($this->send)([
        1, null, [], ['type' => 'custom'], ['type' => 'magic', 'name' => 'x'], ['type' => 'custom', 'name' => 'x', 'occurredAt' => 'now'],
        ['type' => 'exception', 'name' => 'x'], ['type' => 'exception', 'exception' => 'text'],
        ['type' => 'custom', 'name' => str_repeat('n', 100_000), 'durationMs' => -4, 'status' => str_repeat('s', 100), 'statusCode' => 'x', 'attributes' => 'y'],
    ])->assertAccepted()->assertJson(['accepted' => 1]);

    expect(Event::query()->sole())->duration_us->toBe(0)->status_code->toBeNull();
    $this->machine->post('/api/v1/ingest/events', ['events' => 'x'])->assertUnprocessable();
});

it('treats SQL in values as text', function (): void {
    $name = "x'); drop table events; --";
    ($this->send)([['type' => 'custom', 'name' => $name, 'host' => ':events ? $1']])->assertAccepted();

    expect(Event::query()->sole())->name->toBe($name)->host->toBe(':events ? $1');
});
