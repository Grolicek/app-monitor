<?php

declare(strict_types=1);

use App\Core\Enums\ProblemKind;
use App\Core\Enums\ProblemState;
use App\Core\Events\IssueFloodStarted;
use App\Core\Events\ProblemOpened;
use App\Core\Events\ProblemReopened;
use App\Core\Events\ProblemRepeated;
use App\Core\Events\ProblemResolved;
use App\Models\ProblemIssue;
use App\Modules\Issues\IssueException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Issues\IssueFixtures;

beforeEach(function () {
    $this->freezeTime();
    Http::preventStrayRequests();
});

function fakeGitLab(string $state = 'opened'): void
{
    Http::fake(['git.example.com/*' => Http::response(IssueFixtures::gitLabIssue($state))]);
}

/** @return list<string> */
function sentCalls(): array
{
    return Http::recorded()->map(fn (array $pair): string => $pair[0]->method().' '.$pair[0]->url())->all();
}

it('waits for the minimum of occurrences and then creates one issue', function () {
    fakeGitLab();
    $problem = IssueFixtures::problem(IssueFixtures::environment(), ['occurrences' => 1]);
    event(new ProblemOpened($problem));

    foreach (range(2, 100) as $occurrences) {
        $problem->update(['occurrences' => $occurrences]);
        event(new ProblemRepeated($problem));
        expect(ProblemIssue::query()->count())->toBe($occurrences >= 3 ? 1 : 0);
    }

    expect(sentCalls())->toBe(['POST https://git.example.com/api/v4/projects/team%2Fshop/issues']);
});

it('creates nothing on its own when a rule forbids it', function (Closure $problem) {
    Http::fake();
    event(new ProblemRepeated($problem()));

    Http::assertNothingSent();
})->with([
    'observed project' => fn () => IssueFixtures::problem(IssueFixtures::environment(project: ['observe_only' => true])),
    'outage' => fn () => IssueFixtures::problem(IssueFixtures::environment(), ['kind' => ProblemKind::Silence]),
    'muted problem' => fn () => IssueFixtures::problem(IssueFixtures::environment(), ['state' => ProblemState::Muted]),
    'other environment' => function () {
        $environment = IssueFixtures::environment();
        $environment->update(['is_production' => false]);

        return IssueFixtures::problem($environment);
    },
    'disabled connection' => function () {
        $environment = IssueFixtures::environment();
        $environment->project->issueConnection->update(['is_enabled' => false]);

        return IssueFixtures::problem($environment);
    },
]);

it('stops at the hourly limit and names the flood once', function () {
    fakeGitLab();
    Event::fake([IssueFloodStarted::class]);
    $environment = IssueFixtures::environment();

    foreach (range(1, 8) as $index) {
        event(new ProblemRepeated(IssueFixtures::problem($environment)));
    }

    expect(ProblemIssue::query()->count())->toBe(5);
    Event::assertDispatchedTimes(IssueFloodStarted::class, 1);
    Event::assertDispatched(fn (IssueFloodStarted $event) => $event->project->is($environment->project) && $event->maximumPerHour === 5);

    $this->travel(61)->minutes();
    event(new ProblemRepeated(IssueFixtures::problem($environment)));

    expect(ProblemIssue::query()->count())->toBe(6);
});

it('comments repeats at most once a day', function () {
    fakeGitLab();
    $problem = IssueFixtures::problem(IssueFixtures::environment());
    IssueFixtures::issue($problem);
    $problem->update(['occurrences' => 40]);
    event(new ProblemRepeated($problem));
    Http::assertNothingSent();

    $this->travel(25)->hours();
    event(new ProblemRepeated($problem));
    event(new ProblemRepeated($problem));

    expect(sentCalls())->toBe(['POST https://git.example.com/api/v4/projects/team%2Fshop/issues/7/notes'])
        ->and($problem->issue()->first()->reported_occurrences)->toBe(40);
    Http::assertSent(fn (Request $request) => str_contains($request['body'], 'Seen 37 more times, 40 times in total'));
});

it('reopens a closed issue and comments when the problem returns', function () {
    fakeGitLab('closed');
    $problem = IssueFixtures::problem(IssueFixtures::environment());
    IssueFixtures::issue($problem, ['is_open' => false]);
    event(new ProblemReopened($problem));

    expect(sentCalls())->toBe([
        'GET https://git.example.com/api/v4/projects/team%2Fshop/issues/7',
        'PUT https://git.example.com/api/v4/projects/team%2Fshop/issues/7',
        'POST https://git.example.com/api/v4/projects/team%2Fshop/issues/7/notes',
    ])->and($problem->issue()->first()->is_open)->toBeTrue();
});

it('creates a new issue when the earlier one was deleted', function () {
    Http::fake([
        'git.example.com/api/v4/projects/team%2Fshop/issues/7' => Http::response(status: 404),
        'git.example.com/*' => Http::response([...IssueFixtures::gitLabIssue(), 'iid' => 8]),
    ]);
    $problem = IssueFixtures::problem(IssueFixtures::environment());
    IssueFixtures::issue($problem);
    event(new ProblemReopened($problem));

    expect($problem->issue()->first()->external_id)->toBe('8');
});

it('comments a resolved problem and never closes the issue', function () {
    fakeGitLab();
    $problem = IssueFixtures::problem(IssueFixtures::environment(), ['state' => ProblemState::Resolved, 'resolved_at' => now()]);
    IssueFixtures::issue($problem);
    event(new ProblemResolved($problem));

    expect(sentCalls())->toBe(['POST https://git.example.com/api/v4/projects/team%2Fshop/issues/7/notes'])
        ->and($problem->issue()->first()->is_open)->toBeTrue();
});

it('leaves an existing issue alone while the project only observes', function () {
    Http::fake();
    $problem = IssueFixtures::problem(IssueFixtures::environment(project: ['observe_only' => true]));
    IssueFixtures::issue($problem);
    event(new ProblemReopened($problem));

    Http::assertNothingSent();
});

it('records the reason when a comment is refused', function () {
    Http::fake(['git.example.com/*' => Http::response(status: 401)]);
    $problem = IssueFixtures::problem(IssueFixtures::environment());
    IssueFixtures::issue($problem);

    expect(fn () => event(new ProblemReopened($problem)))->toThrow(IssueException::class);
    expect($problem->environment->project->issueConnection()->first()->last_error)->toBe('The tracker refused the token.');
});

it('synchronizes the open state', function () {
    Http::fake([
        'git.example.com/*/issues/7' => Http::response(IssueFixtures::gitLabIssue('closed')),
        'git.example.com/*/issues/8' => Http::response(IssueFixtures::gitLabIssue()),
        'git.example.com/*/issues/9' => Http::response(status: 404),
    ]);
    $environment = IssueFixtures::environment();

    foreach (['7', '8', '9'] as $externalId) {
        IssueFixtures::issue(IssueFixtures::problem($environment), ['external_id' => $externalId]);
    }

    $this->artisan('issues:sync')->assertSuccessful();

    expect(ProblemIssue::query()->orderBy('external_id')->pluck('is_open')->all())->toBe([false, true, false]);
});
