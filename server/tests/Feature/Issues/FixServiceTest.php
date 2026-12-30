<?php

declare(strict_types=1);

use App\Core\Enums\ProblemActivityType;
use App\Core\Enums\ProblemKind;
use App\Models\ProblemActivity;
use App\Modules\Issues\FixService;
use App\Modules\Issues\IssueException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Issues\IssueFixtures;

beforeEach(fn () => Http::preventStrayRequests());

$gitLab = [...IssueFixtures::GITLAB, 'fixRef' => 'main', 'fixTriggerToken' => 'trigger-token'];
$gitHub = [...IssueFixtures::GITHUB, 'fixRef' => 'main', 'fixWorkflow' => 'propose-fix.yml'];

it('is available only for a code problem of a project with a job', function () use ($gitLab) {
    $service = app(FixService::class);
    $configured = IssueFixtures::environment(config: $gitLab);

    expect($service->isAvailable(IssueFixtures::problem($configured)))->toBeTrue()
        ->and($service->isAvailable(IssueFixtures::problem($configured, ['kind' => ProblemKind::Silence])))->toBeFalse()
        ->and($service->isAvailable(IssueFixtures::problem(IssueFixtures::environment())))->toBeFalse();
});

it('starts a GitLab pipeline once with an untrusted context', function () use ($gitLab) {
    Http::fake(['git.example.com/*' => Http::response(['web_url' => 'https://git.example.com/team/shop/-/pipelines/9'], 201)]);
    $problem = IssueFixtures::problem(IssueFixtures::environment(config: $gitLab), [
        'context' => ['message' => 'Mail jane@example.com $(rm -rf /) '.str_repeat('ž', 9000)],
    ]);
    $service = app(FixService::class);

    expect($service->propose($problem))->toBe('https://git.example.com/team/shop/-/pipelines/9')
        ->and(ProblemActivity::query()->sole()->type)->toBe(ProblemActivityType::FixRequested);
    expect(fn () => $service->propose($problem))->toThrow(IssueException::class, 'a moment ago');

    Http::assertSentCount(1);
    Http::assertSent(function (Request $request) use ($problem) {
        $encoded = $request['variables']['MONITOR_UNTRUSTED_CONTEXT_BASE64'];
        $context = json_decode(base64_decode($encoded, true), true, flags: JSON_THROW_ON_ERROR);

        return $request->url() === 'https://git.example.com/api/v4/projects/team%2Fshop/trigger/pipeline'
            && $request['token'] === 'trigger-token'
            && ! $request->hasHeader('PRIVATE-TOKEN')
            && $request['variables']['MONITOR_PROBLEM_ID'] === (string) $problem->id
            && $context['untrusted'] === true
            && ! str_contains($context['message'], 'jane@')
            && strlen($encoded) <= 8000;
    });
});

it('dispatches a GitHub workflow', function () use ($gitHub) {
    Http::fake(['api.github.com/*' => Http::response(status: 204)]);
    $problem = IssueFixtures::problem(IssueFixtures::environment('github', $gitHub));

    expect(app(FixService::class)->propose($problem))->toBe('https://github.com/team/shop/actions/workflows/propose-fix.yml');
    Http::assertSent(fn (Request $request) => $request->url() === 'https://api.github.com/repos/team/shop/actions/workflows/propose-fix.yml/dispatches'
        && $request['ref'] === 'main'
        && $request['inputs']['problem_id'] === (string) $problem->id
        && array_keys($request['inputs']) === ['problem_id', 'problem_url', 'untrusted_context_base64']);
});

it('can be asked again after a failure', function () use ($gitLab) {
    Http::fakeSequence()->pushStatus(500)->push(['web_url' => 'https://git.example.com/p/1']);
    $problem = IssueFixtures::problem(IssueFixtures::environment(config: $gitLab));
    $service = app(FixService::class);

    expect(fn () => $service->propose($problem))->toThrow(IssueException::class);
    expect($service->propose($problem))->toBe('https://git.example.com/p/1');
});
