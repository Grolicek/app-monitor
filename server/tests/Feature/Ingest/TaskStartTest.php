<?php

declare(strict_types=1);

use App\Core\Contracts\EventStore;
use App\Models\Event;
use App\Models\MetricBucket;
use App\Models\Problem;
use App\Models\ScheduledTask;
use App\Modules\Problems\Evaluation\EnvironmentEvaluator;
use Tests\Feature\Ingest\Machine;

beforeEach(function (): void {
    $this->machine = Machine::create($this);
    $this->travelTo('2026-07-01 01:59:30');
    $task = ['name' => 'php artisan import', 'cron' => '0 2 * * *', 'timezone' => 'UTC', 'repeatSeconds' => 0];
    $this->machine->post('/api/v1/ingest/schedule', ['tasks' => [$task]])->assertAccepted();
    $this->send = function (string $status, ?int $seconds = null, string $at = '2026-07-01 02:00:00'): void {
        $this->machine->sendRecords([Machine::record('scheduled-task', [
            'name' => 'php artisan import', 'cron' => '0 2 * * *', 'status' => $status,
            'timestamp' => strtotime("{$at} UTC") + 0.5, 'duration' => $seconds === null ? null : $seconds * 1_000_000,
            'trace_id' => bin2hex(random_bytes(8)),
        ])])->assertAccepted()->assertJson(['accepted' => 1]);
    };
    $this->titles = function (): array {
        app(EnvironmentEvaluator::class)->evaluate($this->machine->environment->fresh(['project.workspace']));

        return Problem::query()->where('kind', 'scheduled_task')->whereNot('state', 'resolved')->pluck('title')->all();
    };
});

it('does not take a long run for a missed one', function (): void {
    $this->travelTo('2026-07-01 02:00:01');
    ($this->send)('started');
    $this->travelTo('2026-07-01 02:50:00');

    expect(($this->titles)())->toBe([])->and(ScheduledTask::query()->sole()->isRunning())->toBeTrue();

    ($this->send)('processed', 3000);

    expect(($this->titles)())->toBe([])
        ->and(ScheduledTask::query()->sole())->running_since->toBeNull()->last_status->toBe('processed')
        ->and(ScheduledTask::query()->sole()->next_due_at->toDateTimeString())->toBe('2026-07-02 02:00:00');
});

it('reports a run that never ends after an hour', function (): void {
    $this->travelTo('2026-07-01 02:00:01');
    ($this->send)('started');
    $this->travelTo('2026-07-01 03:00:30');

    expect(($this->titles)())->toBe(['The scheduled task php artisan import did not finish']);
});

it('waits three usual durations when they are longer than an hour', function (): void {
    ScheduledTask::query()->sole()->update(['last_duration_us' => 7200 * 1_000_000]);
    $this->travelTo('2026-07-01 02:00:01');
    ($this->send)('started');

    $this->travelTo('2026-07-01 07:59:00');
    expect(($this->titles)())->toBe([]);

    $this->travelTo('2026-07-01 08:01:00');
    expect(($this->titles)())->toHaveCount(1);
});

it('still reports a task that never started', function (): void {
    $this->travelTo('2026-07-01 02:05:30');

    expect(($this->titles)())->toBe(['The scheduled task php artisan import did not run']);
});

it('forgets a dead run when the next one starts', function (): void {
    $this->travelTo('2026-07-01 02:00:01');
    ($this->send)('started');
    $this->travelTo('2026-07-02 02:00:01');
    ($this->send)('started', at: '2026-07-02 02:00:00');
    $this->travelTo('2026-07-02 02:20:00');

    expect(ScheduledTask::query()->sole()->running_since->toDateTimeString())->toBe('2026-07-02 02:00:00')
        ->and(($this->titles)())->toBe([]);
});

it('keeps a later run going when an earlier one ends', function (): void {
    $this->travelTo('2026-07-01 02:30:00');
    ($this->send)('started');
    ($this->send)('started', at: '2026-07-01 02:10:00');
    ($this->send)('processed', 900);

    expect(ScheduledTask::query()->sole()->running_since->toDateTimeString())->toBe('2026-07-01 02:10:00');
});

it('stores no event and counts no run for a start, also when it arrives late', function (): void {
    $this->travelTo('2026-07-01 02:10:00');
    ($this->send)('started');

    expect(Event::query()->count() + MetricBucket::query()->count())->toBe(0);

    ($this->send)('processed', 5);
    ($this->send)('started');

    expect(ScheduledTask::query()->sole()->running_since)->toBeNull()
        ->and(app(EventStore::class)->latest($this->machine->environment))->toHaveCount(1);
});

it('accepts a start as a plain event', function (): void {
    $this->travelTo('2026-07-01 02:00:01');
    $this->machine->post('/api/v1/ingest/events', ['events' => [[
        'type' => 'scheduled_task', 'name' => 'php artisan import', 'status' => 'started', 'attributes' => ['cron' => '0 2 * * *', 'timezone' => 'UTC'],
    ]]])->assertAccepted()->assertJson(['accepted' => 1]);

    expect(ScheduledTask::query()->sole()->isRunning())->toBeTrue();
});
