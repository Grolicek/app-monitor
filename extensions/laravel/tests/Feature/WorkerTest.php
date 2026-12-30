<?php

declare(strict_types=1);

use Illuminate\Queue\Events\Looping;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Monitor\Laravel\Beat\Beat;
use Monitor\Laravel\Beat\KnownQueues;
use Monitor\Laravel\Recording\Recorder;
use Monitor\Laravel\Tests\Fixtures\SendInvoice;

beforeEach(function (): void {
    Schema::create('jobs', function ($table): void {
        $table->id();
        $table->string('queue')->index();
        $table->longText('payload');
        $table->unsignedTinyInteger('attempts');
        $table->unsignedInteger('reserved_at')->nullable();
        $table->unsignedInteger('available_at');
        $table->unsignedInteger('created_at');
    });
    config(['queue.failed.driver' => 'null']);
});

function work(string $queue = 'default'): void
{
    Artisan::call('queue:work', ['connection' => 'database', '--queue' => $queue, '--stop-when-empty' => true, '--sleep' => 0]);
}

it('records finished, released and failed attempts with their exceptions', function (): void {
    dispatch(new SendInvoice);
    dispatch(new SendInvoice(fails: true));
    work();

    $jobs = $this->delivery()->records('job-attempt');
    $exceptions = $this->delivery()->records('exception');

    expect(array_column($jobs, 'status'))->toBe(['processed', 'released', 'failed'])
        ->and(array_column($jobs, 'attempt'))->toBe([1, 1, 2])
        ->and($jobs[2])->toMatchArray([
            'name' => SendInvoice::class,
            'connection' => 'database',
            'queue' => 'default',
            'exception_preview' => 'The invoice has no customer',
            '_group' => hash('xxh128', SendInvoice::class),
        ])
        ->and($exceptions)->toHaveCount(2)
        ->and($exceptions[1])->toMatchArray(['execution_source' => 'job', 'execution_preview' => SendInvoice::class, 'trace_id' => $jobs[2]['trace_id']]);
});

it('keeps nothing in memory after the work', function (): void {
    foreach (range(1, 20) as $ignored) {
        dispatch(new SendInvoice);
    }

    work();

    expect((fn (): int => count($this->records))->call(app(Recorder::class)))->toBe(0)
        ->and($this->delivery()->records('job-attempt'))->toHaveCount(20);
});

it('never pauses a worker', function (): void {
    expect(Event::until(new Looping('database', 'default')))->toBeNull();
});

it('learns the queues of the workers', function (): void {
    work('high,default');
    $targets = app(KnownQueues::class)->all();

    expect(array_keys($targets))->toBe(['database:high', 'database:default'])
        ->and($targets['database:high']->hasWorker)->toBeTrue();
});

it('sends sizes, a sign of life and a heartbeat through every queue', function (): void {
    work('high');
    dispatch((new SendInvoice)->onQueue('high'));
    dispatch((new SendInvoice)->onQueue('high')->delay(600));
    dispatch((new SendInvoice)->onQueue('forgotten'));
    DB::table('jobs')->where('queue', 'forgotten')->update(['available_at' => time() - 400]);

    expect(app(Beat::class)->run())->toBeTrue();
    [$measurement] = $this->delivery()->records('monitor-queues');
    $queues = array_column($measurement['queues'], null, 'name');

    expect($queues['high'])->toBe(['connection' => 'database', 'name' => 'high', 'waiting' => 1, 'delayed' => 1, 'reserved' => 0, 'oldestDueSeconds' => 0])
        ->and($queues['forgotten']['oldestDueSeconds'])->toBeGreaterThanOrEqual(400)
        ->and($this->delivery()->records('monitor-heartbeat')[0])->toMatchArray(['service' => 'scheduler', 'expectedEverySeconds' => 60])
        ->and(DB::table('jobs')->where('payload', 'like', '%QueueHeartbeat%')->pluck('queue')->all())->toBe(['high']);

    app(Beat::class)->run();
    expect(DB::table('jobs')->where('payload', 'like', '%QueueHeartbeat%')->count())->toBe(1);

    $this->delivery()->messages = [];
    work('high');
    $heartbeats = $this->delivery()->records('monitor-queues');

    expect($heartbeats[0]['heartbeats'][0])->toMatchArray(['connection' => 'database', 'name' => 'high'])
        ->and(array_column($this->delivery()->records('job-attempt'), 'name'))->toBe([SendInvoice::class]);
    app(Beat::class)->run();
    expect(DB::table('jobs')->where('payload', 'like', '%QueueHeartbeat%')->count())->toBe(1);
});

it('takes the queues from the settings', function (): void {
    $this->restart(['monitor.queues' => 'redis:mails, high']);

    expect(array_keys(app(KnownQueues::class)->all()))->toBe(['redis:mails', 'database:high']);
});

it('goes on when the queue and the cache are gone', function (): void {
    Schema::drop('jobs');
    config(['cache.default' => 'database']);
    Cache::forgetDriver('database');
    app()->forgetInstance('cache.store');

    expect(app(Beat::class)->run())->toBeTrue()
        ->and($this->delivery()->records('monitor-heartbeat'))->toHaveCount(1);
});
