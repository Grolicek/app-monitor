<?php

declare(strict_types=1);

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule as Tasks;
use Monitor\Laravel\Beat\Beat;
use Monitor\Laravel\Recording\Recorder;

it('records the runs of tasks and their failures', function (): void {
    Tasks::call(fn () => null)->name('nightly-export')->everyMinute();
    Tasks::call(fn () => throw new DomainException('Disk is full'))->name('backup')->everyMinute()->timezone('Europe/Vienna');
    Tasks::call(fn () => null)->name('skipped')->everyMinute()->when(false);
    Artisan::call('schedule:run');
    app(Recorder::class)->flush();

    $runs = $this->delivery()->records('scheduled-task');
    $tasks = array_column($runs, null, 'name');

    expect(array_column($runs, 'status'))->toBe(['started', 'processed', 'started', 'failed', 'skipped'])
        ->and(array_keys($tasks))->toBe(['nightly-export', 'backup', 'skipped'])
        ->and($tasks['nightly-export'])->toMatchArray(['status' => 'processed', 'cron' => '* * * * *', 'timezone' => 'UTC'])
        ->and($tasks['nightly-export']['_group'])->toBe(hash('xxh128', 'nightly-export,* * * * *,UTC'))
        ->and($tasks['backup'])->toMatchArray(['status' => 'failed', 'exception_preview' => 'Disk is full', 'timezone' => 'Europe/Vienna'])
        ->and($tasks['skipped']['status'])->toBe('skipped')
        ->and($this->delivery()->records('exception'))->toHaveCount(1)
        ->and($this->delivery()->records('exception')[0]['trace_id'])->toBe($tasks['backup']['trace_id']);
});

it('tells the start of a task before the task runs', function (): void {
    $sentBefore = null;
    Tasks::call(function () use (&$sentBefore): void {
        $sentBefore = $this->delivery()->records('scheduled-task');
    })->name('import')->everyMinute();

    Artisan::call('schedule:run');
    app(Recorder::class)->flush();
    $end = $this->delivery()->records('scheduled-task')[1];

    expect($sentBefore)->toHaveCount(1)
        ->and($sentBefore[0])->toMatchArray(['name' => 'import', 'status' => 'started', 'duration' => null, 'timestamp' => $end['timestamp'], '_group' => $end['_group']]);
});

it('adds its own task and never reports it', function (): void {
    Artisan::call('schedule:run');

    expect(collect(app(Schedule::class)->events())->map->getSummaryForDisplay()->all())->toContain(Beat::TASK_NAME)
        ->and($this->delivery()->records('scheduled-task'))->toBe([])
        ->and($this->delivery()->records('monitor-heartbeat'))->toHaveCount(1);
});

it('sends the list of tasks once an hour and after a change', function (): void {
    Tasks::command('inspire')->daily();
    app(Beat::class)->run();
    app(Beat::class)->run();
    $lists = $this->delivery()->records('monitor-schedule');

    expect($lists)->toHaveCount(1)
        ->and($lists[0]['tasks'])->toBe([['name' => 'php artisan inspire', 'cron' => '0 0 * * *', 'timezone' => 'UTC', 'repeatSeconds' => 0]]);

    Tasks::call(fn () => null)->name('new')->everyTenSeconds();
    app(Beat::class)->run();

    expect($this->delivery()->records('monitor-schedule')[1]['tasks'][1])->toMatchArray(['name' => 'new', 'repeatSeconds' => 10]);

    $this->travel(61)->minutes();
    app(Beat::class)->run();

    expect($this->delivery()->records('monitor-schedule'))->toHaveCount(3);
});

it('tries the list again when the agent was away', function (): void {
    $this->delivery()->isWorking = false;
    app(Beat::class)->run();
    app(Beat::class)->run();

    expect($this->delivery()->records('monitor-schedule'))->toHaveCount(2);
});
