<?php

declare(strict_types=1);

use App\Core\Enums\EventType;
use App\Models\Event;
use App\Models\Queue;
use App\Models\Release;
use App\Models\ScheduledTask;
use App\Models\Service;
use Tests\Feature\Ingest\Machine;

beforeEach(function (): void {
    $this->machine = Machine::create($this);
});

it('stores a real delivery of the official agent', function (): void {
    $delivery = json_decode(file_get_contents(base_path('tests/Fixtures/nightwatch-delivery.json')), true);
    $this->travelTo(DateTimeImmutable::createFromFormat('U', (string) ((int) max(array_column($delivery['records'], 'timestamp')) + 5)));

    $this->machine->sendRecords($delivery['records'])->assertAccepted();

    $types = Event::query()->get()->countBy(fn (Event $event): string => $event->type->value);
    $exceptions = Event::query()->where('type', EventType::Exception)->where('name', 'like', '%has no customer')->get();
    $stored = json_encode(Event::query()->get()->toArray(), JSON_UNESCAPED_SLASHES);

    expect($types->keys()->all())->toContain('request', 'exception', 'queued_job', 'job_attempt', 'scheduled_task', 'command', 'outgoing_request')
        ->and($exceptions)->not->toBeEmpty()
        ->and($exceptions->pluck('group_hash')->unique())->toHaveCount(1)
        ->and($exceptions->first()->payload['trace'][0]['isApplication'])->toBeTrue()
        ->and($exceptions->first()->payload['trace'][1]['isApplication'])->toBeFalse()
        ->and($stored)->not->toContain('curl/', 'user-agent', '--ref=abc')
        ->and(Release::query()->pluck('version')->all())->toBe(['abc123'])
        ->and($this->machine->environment->refresh()->current_release)->toBe('abc123')
        ->and(ScheduledTask::query()->where('name', 'php artisan inspire')->sole()->last_status)->toBe('processed');
});

it('keeps the group hash of the official agent for routes and tasks', function (): void {
    $this->machine->sendRecords([Machine::record('request'), Machine::record('scheduled-task')]);

    expect(Event::query()->where('type', 'request')->value('group_hash'))->toBe(hash('xxh128', 'GET|HEAD,,/orders/{order}'))
        ->and(Event::query()->where('type', 'scheduled_task')->value('group_hash'))->toBe(hash('xxh128', 'php artisan report,* * * * *,UTC'));
});

it('removes private data', function (): void {
    $this->machine->sendRecords([
        Machine::record('request', [
            'url' => 'https://jan:pw@shop.test/reset/Ab3dEf6hIj9kLm2nOp5qRs8tUv/jan@example.com?token=abc&page=2',
            'ip' => '93.184.216.34',
            'headers' => '{"cookie":["session"]}',
            'payload' => '{"card":"4111"}',
            'context' => '{"customer":"Jan"}',
            'user' => 'jan@example.com',
        ]),
        Machine::record('exception', [
            'message' => 'Login of jan@example.com from 93.184.216.34 failed: password=hunter2 Authorization: Bearer abcdef123456 https://api.test/x?key=topsecret (Connection: pgsql, SQL: select * from users where name = Jan Novak)',
        ]),
        Machine::record('log', ['level' => 'error', 'message' => 'Token glpat-abcdefghijkl', 'context' => '{"iban":"SK00"}', 'extra' => '{}']),
    ])->assertAccepted()->assertJson(['accepted' => 3]);

    $stored = json_encode(Event::query()->get()->toArray(), JSON_UNESCAPED_SLASHES);

    expect($stored)->not->toContain(
        'jan', 'Jan', 'pw@', '93.184', 'cookie', '4111', 'hunter2', 'abcdef123456', 'topsecret', 'glpat-', 'iban', 'Ab3dEf6h',
    )->toContain('/reset/[redacted]/[email]?token=&page=');
});

it('skips unknown, ignored and broken records and stores the rest', function (): void {
    $this->machine->sendRecords([
        null, 5, 'text', [], ['t' => []], ['t' => 'query'], ['t' => 'request'],
        Machine::record('query', ['sql' => 'select 1']),
        Machine::record('cache-event'),
        Machine::record('user', ['id' => 1, 'name' => 'Jan']),
        Machine::record('invented'),
        Machine::record('request', ['timestamp' => 'yesterday']),
        Machine::record('request', ['timestamp' => -1]),
        Machine::record('request', ['timestamp' => 1e300]),
        Machine::record('request', ['timestamp' => time() - 90 * 86400]),
        Machine::record('scheduled-task', ['cron' => 'never']),
        Machine::record('job-attempt', ['name' => ['a']]),
        Machine::record('exception', ['class' => null]),
        Machine::record('request', ['route_methods' => 'GET', 'route_path' => ['x'], 'duration' => 'long', 'status_code' => 1e99, 'url' => 7]),
        Machine::record('job-attempt', ['duration' => PHP_INT_MAX, 'trace_id' => str_repeat('é', 5000), 'server' => str_repeat('s', 5000)]),
    ])->assertAccepted()->assertJson(['accepted' => 2]);

    expect(Event::query()->count())->toBe(2);
});

it('pulls a time from the future back to the present', function (): void {
    $this->freezeSecond();
    $this->machine->sendRecords([Machine::record('request', ['timestamp' => time() + 86400])])->assertAccepted();

    expect(Event::query()->sole()->occurred_at->equalTo(now()))->toBeTrue();
});

it('stores a repeated batch once', function (): void {
    $records = [Machine::record('request')];

    $this->machine->sendRecords($records)->assertAccepted()->assertJson(['accepted' => 1]);
    $this->machine->sendRecords($records)->assertAccepted()->assertJson(['accepted' => 0]);

    expect(Event::query()->count())->toBe(1);
});

it('requires a list of records', function (): void {
    $this->machine->post('/api/ingest/nightwatch', ['records' => 'x'])->assertUnprocessable();
    $this->machine->post('/api/ingest/nightwatch', ['records' => []])->assertAccepted();
});

it('applies the records of the extension', function (): void {
    $this->machine->sendRecords([
        ['t' => 'monitor-event', 'type' => 'custom', 'name' => 'invoice.sent', 'durationMs' => 1.5],
        ['t' => 'monitor-heartbeat', 'service' => 'Scheduler', 'kind' => 'scheduler', 'expectedEverySeconds' => 60],
        ['t' => 'monitor-heartbeat', 'service' => ['broken']],
        ['t' => 'monitor-queues', 'measuredAt' => now()->toIso8601String(), 'queues' => [['connection' => 'redis', 'name' => 'default', 'waiting' => 3]]],
        ['t' => 'monitor-schedule', 'tasks' => [['name' => 'php artisan report', 'cron' => '0 5 * * *', 'timezone' => 'Europe/Prague', 'repeatSeconds' => 0]]],
        ['t' => 'monitor-unknown'],
    ])->assertAccepted()->assertJson(['accepted' => 4]);

    expect(Event::query()->sole())->name->toBe('invoice.sent')->duration_us->toBe(1500)
        ->and(Service::query()->sole())->slug->toBe('scheduler')->expected_every_seconds->toBe(60)
        ->and(Queue::query()->sole()->waiting)->toBe(3)
        ->and(ScheduledTask::query()->sole()->timezone)->toBe('Europe/Prague');
});
