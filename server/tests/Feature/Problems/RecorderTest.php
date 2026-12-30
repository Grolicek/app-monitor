<?php

declare(strict_types=1);

namespace Tests\Feature\Problems;

use App\Core\Contracts\ProblemRecorder;
use App\Core\Enums\ProblemActivityType;
use App\Core\Enums\ProblemKind;
use App\Core\Enums\ProblemState;
use App\Core\Enums\Severity;
use App\Core\Events\ProblemAcknowledged;
use App\Core\Events\ProblemOpened;
use App\Core\Events\ProblemReopened;
use App\Core\Events\ProblemRepeated;
use App\Core\Events\ProblemResolved;
use App\Core\Events\ProblemWorsened;
use App\Models\Problem;
use App\Models\User;
use App\Modules\Problems\ProblemActions;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use RuntimeException;

require_once __DIR__.'/helpers.php';

beforeEach(function (): void {
    startOn();
    Event::fake([
        ProblemOpened::class, ProblemRepeated::class, ProblemWorsened::class, ProblemReopened::class,
        ProblemResolved::class, ProblemAcknowledged::class,
    ]);
    $this->environment = environment();
    $this->actions = app(ProblemActions::class);
    $this->user = User::factory()->create();
});

function activityTypes(Problem $problem): array
{
    return $problem->activities()->orderBy('id')->get()->map(fn ($activity) => $activity->type)->all();
}

it('opens a problem once and counts the repeats', function (): void {
    $problem = record($this->environment, report(occurrences: 3));

    expect($problem)
        ->state->toBe(ProblemState::Open)
        ->occurrences->toBe(3)
        ->context->toBe(['message' => 'Broken']);

    minutesPass(1);
    $repeated = record($this->environment, report(occurrences: 4));

    expect($repeated->id)->toBe($problem->id)
        ->and($repeated->occurrences)->toBe(7)
        ->and($repeated->first_seen_at->equalTo($problem->first_seen_at))->toBeTrue()
        ->and($repeated->last_seen_at->isAfter($problem->last_seen_at))->toBeTrue()
        ->and(activityTypes($problem))->toBe([ProblemActivityType::Opened]);

    Event::assertDispatchedTimes(ProblemOpened::class, 1);
    Event::assertDispatchedTimes(ProblemRepeated::class, 1);
});

it('does not count a condition that merely persists', function (): void {
    record($this->environment, report(ProblemKind::Silence, occurrences: 0));
    $problem = record($this->environment, report(ProblemKind::Silence, occurrences: 0));

    expect($problem->occurrences)->toBe(1);
    Event::assertNotDispatched(ProblemRepeated::class);
});

it('worsens but never improves while it is open', function (): void {
    $problem = record($this->environment, report());
    $this->actions->acknowledge($problem, $this->user);

    $worse = record($this->environment, report(severity: Severity::Critical));
    $calmer = record($this->environment, report());

    expect($worse->state)->toBe(ProblemState::Open)
        ->and($calmer->severity)->toBe(Severity::Critical)
        ->and(activityTypes($problem))->toBe([
            ProblemActivityType::Opened, ProblemActivityType::Acknowledged, ProblemActivityType::Worsened,
        ]);
    Event::assertDispatchedTimes(ProblemWorsened::class, 1);
});

it('reopens a resolved problem as a regression', function (): void {
    $problem = record($this->environment, report(severity: Severity::Critical));
    $this->actions->resolve($problem, $this->user);
    minutesPass(5);

    $returned = record($this->environment, report());

    expect($returned)
        ->state->toBe(ProblemState::Open)
        ->severity->toBe(Severity::Warning)
        ->regressions->toBe(1)
        ->episode->toBe(2)
        ->resolved_at->toBeNull();
    Event::assertDispatchedTimes(ProblemReopened::class, 1);
});

it('counts a late event of a resolved problem without reopening it', function (): void {
    $problem = record($this->environment, report());
    minutesPass(5);
    $this->actions->resolve($problem, $this->user);

    $late = record($this->environment, report(occurredAt: CarbonImmutable::now()->subMinute()));

    expect($late->state)->toBe(ProblemState::Resolved)->and($late->occurrences)->toBe(2);
});

it('clears a problem once', function (): void {
    $report = report(ProblemKind::Health);
    record($this->environment, $report);
    $recorder = app(ProblemRecorder::class);

    expect($recorder->clear($this->environment, $report->fingerprint)?->state)->toBe(ProblemState::Resolved)
        ->and($recorder->clear($this->environment, $report->fingerprint))->toBeNull()
        ->and($recorder->clear($this->environment, 'health:unknown'))->toBeNull();
    Event::assertDispatchedTimes(ProblemResolved::class, 1);
});

it('fires events only after the commit', function (): void {
    try {
        DB::transaction(function (): void {
            record($this->environment, report());

            throw new RuntimeException('Undo');
        });
    } catch (RuntimeException) {
        Event::assertNotDispatched(ProblemOpened::class);
    }

    expect(Problem::query()->count())->toBe(0);
});

it('keeps a mute until its time has passed', function (): void {
    $problem = record($this->environment, report());
    $this->actions->mute($problem, $this->user, 10);
    minutesPass(9);

    expect(record($this->environment, report())->state)->toBe(ProblemState::Muted);

    minutesPass(1);

    expect(record($this->environment, report())->state)->toBe(ProblemState::Open);
});

it('keeps an endless mute across a recovery and a return', function (): void {
    $report = report(ProblemKind::Health);
    $problem = record($this->environment, $report);
    $this->actions->mute($problem, $this->user);
    app(ProblemRecorder::class)->clear($this->environment, $report->fingerprint);
    minutesPass(60 * 24);

    $returned = record($this->environment, $report);

    expect($returned->state)->toBe(ProblemState::Muted)
        ->and($returned->muted_until)->toBeNull()
        ->and($this->actions->unmute($returned, $this->user)->state)->toBe(ProblemState::Open);
});

it('ends a mute when a person resolves the problem', function (): void {
    $problem = record($this->environment, report());
    $this->actions->mute($problem, $this->user);
    $this->actions->resolve($problem, $this->user);
    minutesPass(1);

    expect(record($this->environment, report())->state)->toBe(ProblemState::Open);
});

it('writes who did what', function (): void {
    $owner = User::factory()->create(['name' => 'Owner']);
    $problem = record($this->environment, report());

    $this->actions->acknowledge($problem, $this->user);
    $this->actions->acknowledge($problem, $this->user);
    $this->actions->mute($problem, $this->user, 30);
    expect($this->actions->unmute($problem, $this->user)->state)->toBe(ProblemState::Acknowledged);
    $this->actions->assign($problem, $this->user, $owner);
    $this->actions->comment($problem, $this->user, 'Looking at it');
    $this->actions->resolve($problem, $this->user);
    $reopened = $this->actions->reopen($problem, $this->user);
    $this->actions->assign($problem, $this->user, null);

    expect($reopened->regressions)->toBe(0)
        ->and($reopened->owner_id)->toBe($owner->id)
        ->and($problem->refresh()->owner_id)->toBeNull()
        ->and($problem->activities()->whereNotNull('user_id')->where('user_id', $this->user->id)->count())->toBe(8)
        ->and(activityTypes($problem))->toBe([
            ProblemActivityType::Opened, ProblemActivityType::Acknowledged, ProblemActivityType::Muted,
            ProblemActivityType::Unmuted, ProblemActivityType::Assigned, ProblemActivityType::Commented,
            ProblemActivityType::Resolved, ProblemActivityType::Reopened, ProblemActivityType::Assigned,
        ]);
    Event::assertDispatchedTimes(ProblemAcknowledged::class, 1);
});

it('ignores actions that do not fit a resolved problem', function (): void {
    $problem = record($this->environment, report());
    $this->actions->resolve($problem, $this->user);

    expect($this->actions->acknowledge($problem, $this->user)->state)->toBe(ProblemState::Resolved)
        ->and($this->actions->mute($problem, $this->user)->state)->toBe(ProblemState::Resolved)
        ->and($this->actions->unmute($problem, $this->user)->state)->toBe(ProblemState::Resolved);
});
