<?php

declare(strict_types=1);

use App\Core\Contracts\IssueTracker;
use App\Core\ModuleRegistry;
use App\Models\ProblemIssue;
use App\Modules\Issues\IssueChange;
use App\Modules\Issues\Jobs\SyncIssues;
use App\Modules\Issues\Jobs\UpdateIssue;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Issues\IssueFixtures;

const PLACE = 'https://git.example.com/api/v4/projects/team%2Fshop/issues';

beforeEach(function () {
    $this->freezeTime();
    Http::preventStrayRequests();
});

/** @return array<string, bool> */
function openByNumber(): array
{
    return ProblemIssue::query()->orderBy('id')->pluck('is_open', 'external_id')->all();
}

it('reads the other issues when one cannot be read', function (int $status, bool $staysOpen) {
    $environment = IssueFixtures::environment();

    foreach (['7', '8', '9'] as $hours => $number) {
        IssueFixtures::issue(IssueFixtures::problem($environment), ['external_id' => $number, 'synced_at' => now()->subHours(10 - $hours)]);
    }

    Http::fake([
        PLACE.'/7' => Http::response('', $status, ['Location' => 'https://elsewhere.example.com/7']),
        '*' => Http::response(IssueFixtures::gitLabIssue('closed')),
    ]);
    $connection = $environment->project->issueConnection;
    SyncIssues::dispatchSync($connection->id);

    expect(openByNumber())->toBe([7 => $staysOpen, 8 => false, 9 => false])
        ->and(ProblemIssue::query()->where('synced_at', '<', now())->count())->toBe(0)
        ->and($connection->refresh()->last_error)->toBeNull();
})->with([
    'moved to another host' => [301, true],
    'deleted' => [404, false],
    'gone' => [410, false],
    'hidden' => [403, true],
    'broken' => [500, true],
]);

it('marks an issue as read even when its answer makes no sense', function () {
    $environment = IssueFixtures::environment();
    IssueFixtures::issue(IssueFixtures::problem($environment));
    Http::fake(['*' => Http::response(['iid' => ['x'], 'web_url' => 'https://git.example.com/x', 'state' => 'opened'])]);

    SyncIssues::dispatchSync($environment->project->issueConnection->id);

    expect(ProblemIssue::query()->sole()->synced_at)->not->toBeNull()
        ->and($environment->project->issueConnection()->sole()->last_error)->not->toBeNull();
});

it('gives up for this run when the tracker refuses everything', function () {
    $environment = IssueFixtures::environment();

    foreach (range(1, 12) as $number) {
        IssueFixtures::issue(IssueFixtures::problem($environment), ['external_id' => (string) $number]);
    }

    Http::fake(['*' => Http::response(status: 401)]);
    SyncIssues::dispatchSync($environment->project->issueConnection->id);

    Http::assertSentCount(5);
    expect(ProblemIssue::query()->whereNotNull('synced_at')->count())->toBe(5)
        ->and($environment->project->issueConnection()->sole()->last_error)->toBe('The tracker refused the token.');
});

it('follows an issue that moved on the same host', function () {
    $environment = IssueFixtures::environment('github', IssueFixtures::GITHUB);
    $problem = IssueFixtures::problem($environment);
    IssueFixtures::issue($problem, ['url' => 'https://github.com/team/shop/issues/7']);
    Http::fake([
        'https://api.github.com/repos/team/shop/issues/7' => Http::response('', 301, ['Location' => 'https://api.github.com/repositories/42/issues/12']),
        'https://api.github.com/repos/team/shop/issues/7/comments' => Http::response('', 307, ['Location' => '/repositories/42/issues/12/comments']),
        'https://api.github.com/repositories/42/issues/12' => Http::response(['number' => 12, 'html_url' => 'https://github.com/team/new/issues/12', 'state' => 'closed']),
        'https://api.github.com/repositories/42/issues/12/comments' => Http::response([], 201),
    ]);

    SyncIssues::dispatchSync($environment->project->issueConnection->id);
    expect(ProblemIssue::query()->sole())->url->toBe('https://github.com/team/new/issues/12')->external_id->toBe('7')->is_open->toBeFalse();

    UpdateIssue::dispatchSync($problem->id, IssueChange::Reopened);
    expect(ProblemIssue::query()->sole()->is_open)->toBeTrue();
    Http::assertSent(fn (Request $request) => $request->method() === 'PATCH' && str_ends_with($request->url(), '/repositories/42/issues/12'));
    Http::assertSent(fn (Request $request) => $request->method() === 'POST' && str_ends_with($request->url(), '/repositories/42/issues/12/comments'));
});

it('sends the token to no other place than the address of the tracker', function (string $location) {
    Http::fake([PLACE.'/7' => Http::response('', 301, ['Location' => $location]), '*' => Http::response(IssueFixtures::gitLabIssue())]);
    $tracker = app(ModuleRegistry::class)->get(IssueTracker::class, 'gitlab');

    expect(fn () => $tracker->find(IssueFixtures::GITLAB, '7'))->toThrow('redirects');
    Http::assertSentCount(1);
})->with([
    'other host' => 'https://evil.example.com/api/v4/projects/1/issues/7',
    'other port' => 'https://git.example.com:8443/api/v4/projects/1/issues/7',
    'plain text' => 'http://git.example.com/api/v4/projects/1/issues/7',
    'user name' => 'https://git.example.com@evil.example.com/api/v4/projects/1/issues/7',
    'outside the interface' => 'https://git.example.com/users/sign_in',
    'climbing out' => 'https://git.example.com/api/v4/../../hooks/issues/7',
    'nowhere' => '',
]);

it('stops following a circle', function () {
    Http::fake([PLACE.'/7' => Http::response('', 301, ['Location' => PLACE.'/7'])]);
    $tracker = app(ModuleRegistry::class)->get(IssueTracker::class, 'gitlab');

    expect(fn () => $tracker->find(IssueFixtures::GITLAB, '7'))->toThrow('redirects');
    expect(count(Http::recorded()))->toBeLessThan(6);
});
