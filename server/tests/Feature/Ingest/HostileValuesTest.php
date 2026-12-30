<?php

declare(strict_types=1);

use App\Core\Enums\EventType;
use App\Models\Event;
use App\Models\MetricBucket;
use App\Models\ScheduledTask;
use App\Models\Service;
use Tests\Feature\Ingest\Machine;

const ENDLESS_NUMBER = '@endless@';

function hostileValues(): array
{
    return [
        ENDLESS_NUMBER, 1e308, -1e308, 1e-300, 0.0000001, -1, PHP_INT_MAX, true, null, '', [], ['a'], [['a' => ['b' => [1, [2]]]]],
        str_repeat('é', 5000), str_repeat("\u{FDFA}", 100), 'https://shop.test/a'.str_repeat('é', 1200), "\0", "a\0b",
        '1e999', '0000-01-01T00:00:00Z', '0001-01-01T00:00:00+14:00', '9999-12-31T23:59:59-14:00', '2026-02-31T25:61:61+99:99',
    ];
}

/**
 * @param  array<string, mixed>  $valid
 * @return list<array<string, mixed>>
 */
function mutations(array $valid): array
{
    $mutations = [];

    foreach (array_keys($valid) as $field) {
        foreach (hostileValues() as $value) {
            $mutations[] = [...$valid, $field => $value];

            if (is_array($valid[$field])) {
                $mutations[] = [...$valid, $field => [$value]];
                $mutations[] = [...$valid, $field => ['x' => $value, "a\0b" => $value]];

                foreach (array_is_list($valid[$field]) ? $valid[$field] : [] as $entry) {
                    foreach (is_array($entry) ? array_keys($entry) : [] as $name) {
                        $mutations[] = [...$valid, $field => [[...$entry, $name => $value]]];
                    }
                }
            }
        }
    }

    return $mutations;
}

function hostileJson(array $body): string
{
    return str_replace('"'.ENDLESS_NUMBER.'"', '1e999', json_encode($body, JSON_THROW_ON_ERROR));
}

beforeEach(function (): void {
    config(['monitor.ingest.requests_per_minute' => 100_000]);
    $this->machine = Machine::create($this);
    $this->events = fn (string $events) => $this->machine->post('/api/v1/ingest/events', '{"events":['.$events.']}');
});

it('stores a batch in which every field of every record is hostile once', function (string $type, array $extra): void {
    $records = mutations([...Machine::record($type), 'execution_source' => 'request', 'execution_preview' => 'GET /', ...$extra]);

    $this->machine->post('/api/ingest/nightwatch', hostileJson(['records' => [...$records, Machine::record('job-attempt', ['name' => 'Last'])]]))
        ->assertAccepted();

    expect(Event::query()->where('name', 'Last')->count())->toBe(1);
})->with([
    ['request', ['route_name' => 'a', 'route_action' => 'b', 'exception_preview' => 'c', 'request_size' => 1, 'queries' => 5]],
    ['exception', ['trace' => [['file' => 'app/a.php', 'line' => 3, 'source' => 'a()', 'code' => ['1' => 'x']]], 'php_version' => '8']],
    ['job-attempt', ['job_id' => 'a', 'exception_preview' => 'c', 'peak_memory_usage' => 5]],
    ['queued-job', ['name' => 'App\\Jobs\\Import', 'connection' => 'redis', 'queue' => 'default', 'job_id' => 'a']],
    ['scheduled-task', ['exception_preview' => 'c']],
    ['command', ['name' => 'report', 'class' => 'A', 'exit_code' => 1]],
    ['outgoing-request', ['host' => 'api.test', 'url' => 'https://api.test/x', 'method' => 'GET', 'status_code' => 500]],
    ['log', ['level' => 'error', 'message' => 'Text']],
    ['monitor-event', [
        'type' => 'exception', 'name' => 'x', 'status' => 'failed', 'group' => 'g', 'occurredAt' => '2026-12-30T10:00:00Z', 'durationMs' => 5,
        'statusCode' => 500, 'traceId' => 't', 'host' => 'h', 'release' => '1', 'attributes' => ['a' => 1, 'cron' => '* * * * *'],
        'exception' => ['class' => 'A', 'message' => 'b', 'file' => 'app/a.php', 'line' => 1, 'trace' => []],
    ]],
    ['monitor-heartbeat', ['service' => 'A', 'kind' => 'worker', 'status' => 'ok', 'summary' => 's', 'release' => '1', 'expectedEverySeconds' => 60]],
    ['monitor-queues', [
        'measuredAt' => '2026-12-30T10:00:00Z',
        'queues' => [['connection' => 'a', 'name' => 'b', 'waiting' => 1, 'delayed' => 1, 'reserved' => 1, 'oldestDueSeconds' => 1]],
        'heartbeats' => [['connection' => 'a', 'name' => 'b', 'at' => '2026-12-30T10:00:00Z']],
    ]],
    ['monitor-schedule', ['tasks' => [['name' => 'a', 'cron' => '* * * * *', 'timezone' => 'UTC', 'repeatSeconds' => 0]]]],
]);

it('answers every hostile report without an error of its own', function (string $path, array $valid): void {
    foreach (mutations($valid) as $body) {
        $response = $this->machine->post($path, hostileJson($body));

        expect($response->status())->toBeLessThan(500, hostileJson($body).' '.$response->exception?->getMessage());
    }
})->with([
    ['/api/deployments', ['deploy' => '1', 'timestamp' => '2026-12-30T10:00:00Z', 'ref' => 'a', 'name' => 'b', 'url' => 'https://a.test/']],
    ['/api/v1/ingest/health', [
        'service' => 'A', 'kind' => 'api', 'httpStatus' => 200, 'error' => 'x',
        'report' => ['status' => 'pass', 'output' => 'x', 'releaseId' => '1', 'checks' => ['db' => [['status' => 'pass', 'observedValue' => 1, 'observedUnit' => 'ms']]]],
    ]],
]);

it('drops a number without an end and keeps its neighbours', function (): void {
    ($this->events)('{"type":"custom","name":"x","attributes":{"n":1e999,"list":[-1e999,2],"m":7}}')->assertAccepted()->assertJson(['accepted' => 1]);

    expect(Event::query()->sole()->payload)->toEqual(['n' => null, 'list' => [null, 2], 'm' => 7]);
});

it('cuts a long status of a task', function (): void {
    ($this->events)('{"type":"scheduled_task","name":"x","status":"aaaaaaaaaaaaaaaaaaaaaaaaa","attributes":{"cron":"* * * * *"}}')->assertAccepted();

    expect(ScheduledTask::query()->sole()->last_status)->toBe(str_repeat('a', 20));
});

it('takes a moment before the year 2000 for no moment', function (string $moment): void {
    ($this->events)('{"type":"custom","name":"x","occurredAt":'.$moment.'}')->assertAccepted()->assertJson(['accepted' => 0]);
})->with(['0.0000001', '1e-300', '"0000-01-01T00:00:00Z"', '"0001-01-01T00:00:00+14:00"']);

it('gives a service with an endless slug a short one', function (): void {
    $this->machine->post('/api/v1/ingest/heartbeat', ['service' => str_repeat("\u{FDFA}", 100)])->assertAccepted();

    expect(strlen(Service::query()->sole()->slug))->toBeLessThanOrEqual(255);
});

it('stops a full bucket at the largest number', function (): void {
    $record = Machine::record('request', ['timestamp' => time() - 1]);
    $this->machine->sendRecords([$record])->assertAccepted();
    MetricBucket::query()->update(['count' => 2_147_483_647, 'duration_sum_us' => PHP_INT_MAX]);
    $this->machine->sendRecords([[...$record, 'server' => 'web-2']])->assertAccepted();

    expect(MetricBucket::query()->pluck('count')->unique()->all())->toBe([2_147_483_647])
        ->and(Event::query()->where('type', EventType::Request)->count())->toBe(2);
});
