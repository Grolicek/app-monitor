<?php

declare(strict_types=1);

use App\Core\Enums\ServiceStatus;
use App\Models\Check;
use App\Models\Environment;
use App\Modules\Checks\CheckRunner;
use App\Modules\Checks\Jobs\RunCheck;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    Http::preventStrayRequests();
    $this->travelTo('2026-05-01 12:00:05');
});

/** @param array<string, mixed> $attributes */
function httpCheck(array $attributes = []): Check
{
    return Check::query()->create([
        'environment_id' => Environment::factory()->create()->id,
        'type' => 'http',
        'name' => 'Home page',
        'config' => ['url' => 'https://shop.example.com/'],
        ...$attributes,
    ])->refresh();
}

it('queues only active checks that are due', function () {
    Queue::fake();
    $due = [
        httpCheck(),
        httpCheck(['last_run_at' => '2026-05-01 11:59:55']),
        httpCheck(['last_run_at' => '2026-05-01 11:55:59', 'interval_seconds' => 300]),
    ];
    httpCheck(['is_enabled' => false]);
    httpCheck(['last_run_at' => '2026-05-01 12:00:01']);
    httpCheck(['last_run_at' => '2026-05-01 11:58:00', 'interval_seconds' => 300]);

    $this->artisan('checks:run')->assertSuccessful();

    expect(Queue::pushed(RunCheck::class)->pluck('checkId')->all())->toBe(array_column($due, 'id'));
});

it('does not queue a check twice while it waits', function () {
    Queue::fake();
    httpCheck();

    $this->artisan('checks:run');
    $this->artisan('checks:run');

    Queue::assertPushedTimes(RunCheck::class, 1);
});

it('saves results and counts failures in a row', function () {
    Http::fakeSequence()->pushStatus(500)->pushStatus(500)->pushStatus(200);
    $check = httpCheck();
    $runner = app(CheckRunner::class);
    $runner->run($check);
    $runner->run($check);

    expect($check->fresh())
        ->last_status->toBe(ServiceStatus::Critical)
        ->last_summary->toBe('Answered with status 500, expected 200.')
        ->consecutive_failures->toBe(2)
        ->last_run_at->toDateTimeString()->toBe('2026-05-01 12:00:05');

    $runner->run($check);

    expect($check->fresh())->last_status->toBe(ServiceStatus::Ok)->consecutive_failures->toBe(0);
});

it('survives a check that cannot run', function () {
    $check = httpCheck(['type' => 'missing']);

    expect(app(CheckRunner::class)->run($check)->status)->toBe(ServiceStatus::Unknown)
        ->and($check->fresh()->consecutive_failures)->toBe(1);
});

it('runs at most ten checks at once', function () {
    Http::fake();
    $check = httpCheck();

    foreach (range(1, RunCheck::MAXIMUM_CONCURRENT) as $slot) {
        Cache::lock("checks{$slot}", 60)->get();
    }

    $job = (new RunCheck($check->id))->withFakeQueueInteractions();
    app()->call([$job, 'handle']);

    $job->assertReleased(5);
    Http::assertNothingSent();
});

it('drops a job that waited too long', function () {
    Http::fake();
    $job = new RunCheck(httpCheck()->id);
    $this->travel(10)->minutes();
    app()->call([$job, 'handle']);

    Http::assertNothingSent();
});
