<?php

declare(strict_types=1);

use App\Models\ScheduledTask;
use Tests\Feature\Ingest\Machine;

beforeEach(function (): void {
    $this->machine = Machine::create($this);
    $this->travelTo('2026-07-01 10:00:30');
    $this->list = fn (array $tasks) => $this->machine->post('/api/v1/ingest/schedule', ['tasks' => $tasks]);
    $this->run = fn (string $at, string $status = 'processed', array $extra = []) => $this->machine->sendRecords([
        Machine::record('scheduled-task', ['timestamp' => strtotime("{$at} UTC") + 0.25, 'status' => $status, ...$extra]),
    ])->assertAccepted();
    $this->task = ['name' => 'php artisan report', 'cron' => '* * * * *', 'timezone' => 'UTC', 'repeatSeconds' => 0];
});

it('saves the list with due dates in the timezone of the task', function (): void {
    ($this->list)([$this->task, ['name' => 'nightly', 'cron' => '0 5 * * *', 'timezone' => 'Europe/Prague', 'repeatSeconds' => 0]])->assertAccepted();

    expect(ScheduledTask::query()->where('name', 'nightly')->sole()->next_due_at->toIso8601String())->toBe('2026-07-02T03:00:00+00:00')
        ->and(ScheduledTask::query()->where('name', 'php artisan report')->sole()->next_due_at->toTimeString())->toBe('10:01:00');
});

it('forgets tasks that left the list and keeps the due date of the others', function (): void {
    ($this->list)([$this->task, [...$this->task, 'name' => 'gone']])->assertAccepted();
    $this->travel(10)->minutes();
    ($this->list)([$this->task])->assertAccepted();

    expect(ScheduledTask::query()->sole())->name->toBe('php artisan report')
        ->and(ScheduledTask::query()->sole()->next_due_at->toTimeString())->toBe('10:01:00')
        ->and(ScheduledTask::query()->sole()->listed_at->toTimeString())->toBe('10:10:30');

    ($this->list)([])->assertAccepted();

    expect(ScheduledTask::query()->count())->toBe(0);
});

it('matches runs with the listed task and counts failures in a row', function (): void {
    ($this->list)([$this->task])->assertAccepted();
    $this->travelTo('2026-07-01 10:05:30');

    ($this->run)('2026-07-01 10:01:00', 'failed');
    ($this->run)('2026-07-01 10:02:00', 'failed');

    expect(ScheduledTask::query()->sole())->last_status->toBe('failed')->consecutive_failures->toBe(2)->last_duration_us->toBe(9000)
        ->and(ScheduledTask::query()->sole()->next_due_at->toTimeString())->toBe('10:03:00');

    ($this->run)('2026-07-01 10:03:00');

    expect(ScheduledTask::query()->sole())->last_status->toBe('processed')->consecutive_failures->toBe(0)
        ->and(ScheduledTask::query()->sole()->last_run_at->toTimeString())->toBe('10:03:00');
});

it('applies a run once and ignores an older one', function (): void {
    $this->travelTo('2026-07-01 10:05:30');
    ($this->run)('2026-07-01 10:03:00', 'failed');
    ($this->run)('2026-07-01 10:03:00', 'failed', ['trace_id' => 'again']);
    ($this->run)('2026-07-01 10:01:00');

    expect(ScheduledTask::query()->sole())->consecutive_failures->toBe(1)->last_status->toBe('failed');
});

it('treats a skipped run as no failure', function (): void {
    ($this->list)([$this->task])->assertAccepted();
    $this->travelTo('2026-07-01 10:05:30');
    ($this->run)('2026-07-01 10:01:00', 'skipped');

    expect(ScheduledTask::query()->sole())->last_status->toBe('skipped')->consecutive_failures->toBe(0)->last_run_at->toBeNull()
        ->and(ScheduledTask::query()->sole()->next_due_at->toTimeString())->toBe('10:02:00');

    ($this->run)('2026-07-01 10:02:00');
    ($this->run)('2026-07-01 10:02:01', 'skipped');

    expect(ScheduledTask::query()->sole()->last_status)->toBe('processed');
});

it('moves the due date of a task that repeats within a minute', function (): void {
    $this->travelTo('2026-07-01 10:05:30');
    ($this->run)('2026-07-01 10:03:10', 'processed', ['repeat_seconds' => 10]);

    expect(ScheduledTask::query()->sole()->next_due_at->toTimeString())->toBe('10:03:20');

    ($this->run)('2026-07-01 10:03:50', 'processed', ['repeat_seconds' => 10]);

    expect(ScheduledTask::query()->sole()->next_due_at->toTimeString())->toBe('10:04:00');
});

it('skips broken tasks and refuses a list without any valid one', function (): void {
    ($this->list)([1, [], [...$this->task, 'cron' => '99 * * * *'], [...$this->task, 'timezone' => 'Mars/Base'], $this->task])
        ->assertAccepted()->assertJson(['accepted' => 1]);
    ($this->list)([['name' => 'x']])->assertUnprocessable();
    $this->machine->post('/api/v1/ingest/schedule', [])->assertUnprocessable();

    expect(ScheduledTask::query()->count())->toBe(1);
});

it('accepts a date that never comes and caps the number of tasks', function (): void {
    ($this->list)([[...$this->task, 'cron' => '0 0 30 2 *']])->assertAccepted();

    expect(ScheduledTask::query()->sole()->next_due_at)->toBeNull();

    ($this->list)(array_map(fn (int $i): array => [...$this->task, 'name' => "task {$i}"], range(1, 600)))->assertAccepted()->assertJson(['accepted' => 500]);
    ($this->run)('2026-07-01 10:00:00', 'processed', ['name' => 'one more']);

    expect(ScheduledTask::query()->count())->toBe(500);
});
