<?php

declare(strict_types=1);

namespace Tests\Feature\Problems;

use App\Core\Contracts\ProblemRecorder;
use App\Core\Enums\DeliveryStatus;
use App\Core\Enums\EventType;
use App\Core\Enums\NotificationReason;
use App\Core\Enums\ProblemActivityType;
use App\Core\Enums\ProblemKind;
use App\Core\Enums\ProblemState;
use App\Core\Enums\Severity;
use App\Core\Events\IssueFloodStarted;
use App\Models\NotificationDelivery;
use App\Models\Problem;
use App\Models\Service;
use App\Models\User;
use App\Modules\Problems\Notifications\ChannelTester;
use App\Modules\Problems\Notifications\DeliverNotification;
use App\Modules\Problems\Notifications\DigestPlanner;
use App\Modules\Problems\ProblemActions;
use Illuminate\Support\Facades\Queue;

require_once __DIR__.'/helpers.php';

beforeEach(function (): void {
    startOn();
    $this->environment = environment();
    $this->channel = channelFor($this->environment);
    $this->actions = app(ProblemActions::class);
    $this->user = User::factory()->create(['name' => 'Ada']);
});

function clearProblem(Problem $problem): void
{
    app(ProblemRecorder::class)->clear($problem->environment, $problem->fingerprint);
}

it('sends a critical problem in production at once and its end', function (): void {
    $problem = record($this->environment, report(ProblemKind::Health, Severity::Critical));
    plan($this->environment);
    plan($this->environment);
    clearProblem($problem);
    plan($this->environment);

    expect(RecordingChannel::reasons())->toBe(['opened', 'resolved'])
        ->and($this->channel->refresh()->last_delivered_at)->not->toBeNull()
        ->and($problem->activities()->where('type', ProblemActivityType::Notified)->count())->toBe(2);
});

it('sends nothing at once for a warning or outside production', function (): void {
    record($this->environment, report());
    $staging = environment(['is_production' => false]);
    channelFor($staging);
    $problem = record($staging, report(ProblemKind::Health, Severity::Critical));
    plan($this->environment);
    plan($staging);
    clearProblem($problem);

    expect(RecordingChannel::$messages)->toBe([]);
});

it('says that a warning became critical and that a problem returned', function (): void {
    record($this->environment, report());
    plan($this->environment);
    $problem = record($this->environment, report(severity: Severity::Critical));
    plan($this->environment);
    $this->actions->resolve($problem, $this->user);
    minutesPass(1);
    record($this->environment, report(severity: Severity::Critical));
    plan($this->environment);

    expect(RecordingChannel::reasons())->toBe(['worsened', 'resolved', 'reopened'])
        ->and(RecordingChannel::$messages[1]->summary)->toContain('Ada');
});

it('sends one message for a storm of 300 failures', function (): void {
    foreach (range(1, 3) as $batch) {
        events($this->environment, EventType::JobAttempt, 100, 'failed', 'App\Jobs\Import');
        evaluate($this->environment);
    }

    expect(Problem::query()->sole()->occurrences)->toBe(300)
        ->and(RecordingChannel::$messages)->toHaveCount(1);
});

it('waits while a condition flaps', function (): void {
    $problem = record($this->environment, report(ProblemKind::Health, Severity::Critical));
    plan($this->environment);
    clearProblem($problem);

    foreach (range(1, 5) as $round) {
        minutesPass(1);
        record($this->environment, report(ProblemKind::Health, Severity::Critical));
        plan($this->environment);
        minutesPass(1);
        clearProblem($problem);
        plan($this->environment);
    }

    expect(RecordingChannel::reasons())->toBe(['opened', 'resolved']);

    record($this->environment, report(ProblemKind::Health, Severity::Critical));
    minutesPass(5);
    plan($this->environment);
    expect(RecordingChannel::reasons())->toBe(['opened', 'resolved', 'reopened']);
});

it('escalates after 30 minutes without an acknowledgement', function (bool $isAcknowledged): void {
    channelFor($this->environment, ['name' => 'Second person', 'is_escalation' => true]);
    $problem = record($this->environment, report(severity: Severity::Critical));
    plan($this->environment);
    minutesPass(29);
    plan($this->environment);
    expect(RecordingChannel::reasons())->toBe(['opened']);

    if ($isAcknowledged) {
        $this->actions->acknowledge($problem, $this->user);
    }

    minutesPass(1);
    plan($this->environment);
    minutesPass(1);
    plan($this->environment);

    expect(RecordingChannel::reasons())->toBe($isAcknowledged ? ['opened'] : ['opened', 'escalated']);

    $this->actions->resolve($problem, $this->user);
    expect(RecordingChannel::reasons())->toHaveCount($isAcknowledged ? 2 : 4);
})->with([true, false]);

it('reminds once a day while the problem is open', function (): void {
    $problem = record($this->environment, report(severity: Severity::Critical));
    plan($this->environment);

    foreach (range(1, 3) as $day) {
        minutesPass(24 * 60 - 1);
        plan($this->environment);
        minutesPass(1);
        plan($this->environment);
        plan($this->environment);
    }

    expect(RecordingChannel::reasons())->toBe(['opened', 'reminder', 'reminder', 'reminder']);

    $this->actions->acknowledge($problem, $this->user);
    minutesPass(24 * 60);
    plan($this->environment);
    expect(RecordingChannel::$messages)->toHaveCount(4);
});

it('stays silent for a muted problem and speaks when the mute ends', function (): void {
    $problem = record($this->environment, report(severity: Severity::Critical));
    $this->actions->mute($problem, $this->user, 4);
    evaluate($this->environment);
    expect(RecordingChannel::$messages)->toBe([]);

    minutesPass(4);
    evaluate($this->environment);
    expect(RecordingChannel::reasons())->toBe(['opened'])
        ->and($problem->refresh()->state)->toBe(ProblemState::Open);
});

it('holds everything back during maintenance and sends it afterwards', function (string $subject): void {
    $service = Service::factory()->for($this->environment)->create();
    ($subject === 'service' ? $service : $this->environment)->update(['quiet_until' => now()->addMinutes(10)]);
    record($this->environment, report(severity: Severity::Critical, serviceId: $service->id));
    plan($this->environment);
    expect(RecordingChannel::$messages)->toBe([]);

    minutesPass(11);
    plan($this->environment);
    expect(RecordingChannel::reasons())->toBe(['opened']);
})->with(['service', 'environment']);

it('holds back only availability problems after a release', function (): void {
    $this->environment->releases()->create(['version' => '2', 'deployed_at' => now()]);
    $this->environment->update(['quiet_until' => now()->addMinutes(5)]);
    record($this->environment, report(ProblemKind::Exception, Severity::Critical));
    record($this->environment, report(ProblemKind::Silence, Severity::Critical));
    plan($this->environment);
    expect(RecordingChannel::$messages)->toHaveCount(1);

    minutesPass(5);
    plan($this->environment);
    expect(RecordingChannel::$messages)->toHaveCount(2);
});

it('records what an observed project would have sent', function (): void {
    $environment = environment(project: ['observe_only' => true]);
    channelFor($environment, ['name' => 'Team']);
    channelFor($environment, ['name' => 'Second', 'is_escalation' => true]);
    $problem = record($environment, report(ProblemKind::Health, Severity::Critical));
    plan($environment);
    minutesPass(30);
    plan($environment);
    clearProblem($problem);

    $observed = $problem->activities()->where('type', ProblemActivityType::Notified)->orderBy('id')->get();
    expect(RecordingChannel::$messages)->toBe([])
        ->and(NotificationDelivery::query()->count())->toBe(0)
        ->and($observed->pluck('data.reason')->all())->toBe(['opened', 'escalated', 'resolved'])
        ->and($observed->every(fn ($activity) => $activity->data['observed'] === true))->toBeTrue();
});

it('respects the severity, the projects and the state of a channel', function (): void {
    $this->channel->delete();
    $projectId = $this->environment->project_id;
    channelFor($this->environment, ['name' => 'Critical', 'minimum_severity' => 'critical', 'project_ids' => [$projectId]]);
    channelFor($this->environment, ['name' => 'Other project', 'project_ids' => [$projectId + 1000]]);
    channelFor($this->environment, ['name' => 'Disabled', 'is_enabled' => false]);
    channelFor(environment(), ['name' => 'Other workspace']);
    record($this->environment, report(severity: Severity::Critical));
    plan($this->environment);

    expect(NotificationDelivery::query()->with('channel')->get()->pluck('channel.name')->all())->toBe(['Critical']);
});

it('keeps the error of a failed delivery and sends no recovery', function (): void {
    RecordingChannel::$failure = 'The receiver answered with status 500.';
    $problem = record($this->environment, report(ProblemKind::Health, Severity::Critical));
    plan($this->environment);

    $delivery = NotificationDelivery::query()->sole();
    expect($this->channel->refresh()->last_error)->toBe('The receiver answered with status 500.')
        ->and($delivery->status)->toBe(DeliveryStatus::Failed)
        ->and($problem->activities()->where('type', ProblemActivityType::NotificationFailed)->count())->toBe(1);

    RecordingChannel::$failure = null;
    clearProblem($problem);
    expect(RecordingChannel::$messages)->toBe([]);
});

it('queues one job for each delivery and drops an opening that is outdated', function (): void {
    Queue::fake();
    $problem = record($this->environment, report(ProblemKind::Health, Severity::Critical));
    plan($this->environment);
    plan($this->environment);
    clearProblem($problem);

    $jobs = Queue::pushed(DeliverNotification::class);
    expect($jobs)->toHaveCount(2);

    foreach ([...$jobs, ...$jobs] as $job) {
        app()->call([$job, 'handle']);
    }

    expect(RecordingChannel::$messages)->toBe([])
        ->and(NotificationDelivery::query()->pluck('status')->unique()->all())->toBe([DeliveryStatus::Skipped]);
});

it('never delivers the same job twice', function (): void {
    Queue::fake();
    record($this->environment, report(severity: Severity::Critical));
    plan($this->environment);
    $job = Queue::pushed(DeliverNotification::class)->sole();
    app()->call([$job, 'handle']);
    app()->call([$job, 'handle']);

    expect(RecordingChannel::reasons())->toBe(['opened']);
});

it('collects open problems into one summary each working morning', function (): void {
    startOn('2026-03-04 06:59:00');
    $environment = environment(workspace: ['timezone' => 'Europe/Bratislava', 'settings' => ['digestTime' => '08:00']]);
    channelFor($environment);
    channelFor($environment, ['name' => 'Only critical', 'minimum_severity' => 'critical']);
    channelFor($environment, ['name' => 'Second', 'is_escalation' => true]);
    record($environment, report(key: 'one', occurrences: 4));
    record($environment, report(key: 'two'));
    $muted = record($environment, report(key: 'muted'));
    $this->actions->mute($muted, $this->user);
    $digests = app(DigestPlanner::class);

    $digests->plan();
    expect(RecordingChannel::$messages)->toBe([]);

    minutesPass(1);
    $digests->plan();
    cache()->flush();
    $digests->plan();

    expect(RecordingChannel::reasons())->toBe(['digest'])
        ->and(RecordingChannel::$messages[0]->items)->toHaveCount(2)
        ->and(RecordingChannel::$messages[0]->title)->toBe('2 open problems');

    minutesPass(24 * 60);
    $digests->plan();
    expect(RecordingChannel::$messages)->toHaveCount(2);

    startOn('2026-03-07 08:00:00');
    $digests->plan();
    expect(RecordingChannel::$messages)->toBe([]);
});

it('sends no empty summary later on the same day', function (): void {
    startOn('2026-03-04 08:00:00');
    app(DigestPlanner::class)->plan();
    cache()->flush();
    record($this->environment, report());
    minutesPass(30);
    app(DigestPlanner::class)->plan();

    expect(RecordingChannel::$messages)->toBe([]);
});

it('leaves an observed project out of the summary and notes it once', function (): void {
    $environment = environment(project: ['observe_only' => true]);
    channelFor($environment);
    $problem = record($environment, report());

    foreach (['2026-03-05 08:00:00', '2026-03-06 08:00:00'] as $morning) {
        startOn($morning);
        app(DigestPlanner::class)->plan();
        expect(RecordingChannel::$messages)->toBe([]);
    }

    expect($problem->activities()->where('type', ProblemActivityType::Notified)->count())->toBe(1);
});

it('names a flood of issues once an hour', function (): void {
    event(new IssueFloodStarted($this->environment->project, 5));
    event(new IssueFloodStarted($this->environment->project, 5));

    expect(RecordingChannel::reasons())->toBe([NotificationReason::IssueFlood->value]);
});

it('tests a channel at once', function (): void {
    app(ChannelTester::class)->send($this->channel);

    expect(RecordingChannel::reasons())->toBe(['test']);
});
