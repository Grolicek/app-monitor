<?php

declare(strict_types=1);

namespace Tests\Feature\Problems;

use App\Core\Enums\DeliveryStatus;
use App\Core\Enums\ProblemKind;
use App\Core\Enums\Severity;
use App\Models\NotificationDelivery;
use App\Modules\Problems\Notifications\DeliverNotification;
use App\Modules\Problems\Notifications\DeliveryPlanner;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Queue;
use Mockery;
use RuntimeException;

require_once __DIR__.'/helpers.php';

beforeEach(function (): void {
    startOn();
    $this->environment = environment();
    channelFor($this->environment);
    $this->problem = record($this->environment, report(ProblemKind::Exception, Severity::Critical));
});

function runQueued(int $first = 0): void
{
    foreach (Queue::pushed(DeliverNotification::class)->slice($first) as $job) {
        app()->call([$job, 'handle']);
    }
}

it('sends an alert whose job was lost between the commit and the queue', function (): void {
    Exceptions::fake();
    $working = app(Dispatcher::class);
    $queue = Mockery::mock(Dispatcher::class);
    $queue->shouldReceive('dispatch')->andThrow(new RuntimeException('The queue is away'));
    app()->instance(Dispatcher::class, $queue);
    plan($this->environment);
    app()->instance(Dispatcher::class, $working);
    expect(RecordingChannel::$messages)->toBe([])->and(NotificationDelivery::query()->sole()->status)->toBe(DeliveryStatus::Pending);

    minutesPass(1);
    $this->artisan('problems:evaluate')->assertSuccessful();
    expect(RecordingChannel::$messages)->toBe([]);

    minutesPass(1);
    $this->artisan('problems:evaluate')->assertSuccessful();
    minutesPass(5);
    $this->artisan('problems:evaluate')->assertSuccessful();
    expect(RecordingChannel::reasons())->toBe(['opened']);
});

it('sends once although several jobs wait for the same delivery', function (): void {
    Queue::fake();
    plan($this->environment);

    foreach (range(1, 60) as $minute) {
        minutesPass(1);
        app(DeliveryPlanner::class)->requeueLost();
    }

    expect(Queue::pushed(DeliverNotification::class)->count())->toBeBetween(3, 7);
    runQueued();
    expect(RecordingChannel::reasons())->toBe(['opened']);
});

it('leaves a delivery alone while another job sends it', function (): void {
    Queue::fake();
    plan($this->environment);
    $delivery = NotificationDelivery::query()->sole();
    $delivery->update(['status' => DeliveryStatus::Sending]);
    runQueued();
    app(DeliveryPlanner::class)->requeueLost();
    expect(RecordingChannel::$messages)->toBe([])->and(Queue::pushed(DeliverNotification::class))->toHaveCount(1);

    minutesPass(5);
    app(DeliveryPlanner::class)->requeueLost();
    expect(Queue::pushed(DeliverNotification::class))->toHaveCount(2);
    runQueued();
    expect(RecordingChannel::reasons())->toBe(['opened']);
});

it('does not disturb the pause after a failed attempt', function (): void {
    Queue::fake();
    plan($this->environment);
    NotificationDelivery::query()->update(['error' => 'The receiver answered with status 500.']);
    minutesPass(60);
    app(DeliveryPlanner::class)->requeueLost();
    expect(Queue::pushed(DeliverNotification::class))->toHaveCount(1);

    minutesPass(60);
    app(DeliveryPlanner::class)->requeueLost();
    expect(Queue::pushed(DeliverNotification::class))->toHaveCount(2);
});
