<?php

declare(strict_types=1);

use App\Core\Contracts\IssueTracker;
use App\Core\Enums\ProblemActivityType;
use App\Core\Http\HostResolver;
use App\Core\ModuleRegistry;
use App\Models\Environment;
use App\Models\Problem;
use App\Models\ProblemActivity;
use App\Models\ProblemIssue;
use App\Models\User;
use App\Modules\Issues\IssueException;
use App\Modules\Issues\IssueService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Issues\IssueFixtures;
use Tests\Support\FixedHostResolver;

beforeEach(fn () => Http::preventStrayRequests());

it('creates an issue in GitLab for a person and returns it the second time', function () {
    Http::fake(['git.example.com/*' => Http::response(IssueFixtures::gitLabIssue(), 201)]);
    $user = User::factory()->create();
    $this->actingAs($user);
    $problem = IssueFixtures::problem(IssueFixtures::environment(project: ['observe_only' => true]), ['occurrences' => 1]);

    $issue = app(IssueService::class)->create($problem);
    $again = app(IssueService::class)->create($problem);

    expect($issue->external_id)->toBe('7')
        ->and($again->is($issue))->toBeTrue()
        ->and(ProblemActivity::query()->sole())->type->toBe(ProblemActivityType::IssueCreated)->user_id->toBe($user->id);
    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request) => $request->hasHeader('PRIVATE-TOKEN', 'gitlab-token')
        && $request['title'] === 'RuntimeException in checkout'
        && str_contains($request['description'], 'The cart is empty')
        && str_contains($request['description'], "/problems/{$problem->id}"));
});

it('talks to GitHub and to an enterprise address', function (?string $baseUrl, string $expected) {
    Http::fake(['*' => Http::response(['number' => 5, 'html_url' => 'https://github.com/team/shop/issues/5', 'state' => 'open'], 201)]);
    $config = [...IssueFixtures::GITHUB, 'baseUrl' => $baseUrl];
    $issue = app(IssueService::class)->create(IssueFixtures::problem(IssueFixtures::environment('github', $config)));
    $tracker = app(ModuleRegistry::class)->get(IssueTracker::class, 'github');
    $tracker->comment($config, '5', 'text');
    $tracker->reopen($config, '5');

    expect($issue->external_id)->toBe('5')
        ->and(Http::recorded()->map(fn (array $pair) => $pair[0]->method().' '.$pair[0]->url())->all())->toBe([
            "POST {$expected}/repos/team/shop/issues",
            "POST {$expected}/repos/team/shop/issues/5/comments",
            "PATCH {$expected}/repos/team/shop/issues/5",
        ]);
    Http::assertSent(fn (Request $request) => $request->hasHeader('Authorization', 'Bearer github-token'));
})->with([
    'public' => [null, 'https://api.github.com'],
    'enterprise' => ['https://code.example.com/api/v3/', 'https://code.example.com/api/v3'],
]);

it('refuses a redirect, because it would hand over the token', function () {
    Http::fake(['git.example.com/*' => Http::response(status: 302, headers: ['Location' => 'http://169.254.169.254/'])]);

    expect(fn () => app(IssueService::class)->create(IssueFixtures::problem(IssueFixtures::environment())))
        ->toThrow(IssueException::class, 'redirects');
    Http::assertSentCount(1);
});

it('never calls a tracker at a forbidden address', function () {
    Http::fake();
    $this->app->instance(HostResolver::class, new FixedHostResolver(['git.example.com' => ['169.254.169.254']]));

    expect(fn () => app(IssueService::class)->create(IssueFixtures::problem(IssueFixtures::environment())))
        ->toThrow(IssueException::class, 'not allowed');
    Http::assertNothingSent();
});

it('records a failure without the token or the answer of the tracker', function (Closure $answer, string $reason) {
    Http::fake(['git.example.com/*' => $answer]);
    $problem = IssueFixtures::problem(IssueFixtures::environment());

    expect(fn () => app(IssueService::class)->create($problem))->toThrow(IssueException::class, $reason);
    expect(ProblemIssue::query()->count())->toBe(0)
        ->and(ProblemActivity::query()->sole())->type->toBe(ProblemActivityType::IssueFailed)->data->toBe(['reason' => $reason])
        ->and($problem->environment->project->issueConnection()->first()->last_error)->toBe($reason);
})->with([
    'refused token' => [fn () => Http::response('gitlab-token leaked', 401), 'The tracker refused the token.'],
    'unknown project' => [fn () => Http::response(status: 404), 'The tracker does not know this project, or the token cannot see it.'],
    'no connection' => [fn () => throw new ConnectionException('gitlab-token'), 'The tracker could not be reached.'],
    'strange link' => [fn () => Http::response(['iid' => 1, 'web_url' => 'javascript:alert(1)']), 'The tracker answered without a usable address.'],
]);

it('explains that a project has no connection', function () {
    $problem = Problem::factory()->for(Environment::factory())->create();

    app(IssueService::class)->create($problem);
})->throws(IssueException::class, 'This project has no active issue connection.');

it('validates the project path of a connection', function (string $type, array $config, bool $isValid) {
    $rules = app(ModuleRegistry::class)->all(IssueTracker::class)[$type]::rules();

    expect(validator($config, $rules)->passes())->toBe($isValid);
})->with([
    ['gitlab', IssueFixtures::GITLAB, true],
    ['gitlab', [...IssueFixtures::GITLAB, 'project' => '42'], true],
    ['gitlab', [...IssueFixtures::GITLAB, 'project' => '../../user?x='], false],
    ['github', IssueFixtures::GITHUB, true],
    ['github', [...IssueFixtures::GITHUB, 'repository' => 'team/shop/issues'], false],
]);
