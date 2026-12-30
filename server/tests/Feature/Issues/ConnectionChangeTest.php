<?php

declare(strict_types=1);

use App\Core\Enums\MemberRole;
use App\Core\Enums\ProblemActivityType;
use App\Models\IssueConnection;
use App\Models\Problem;
use App\Models\ProblemActivity;
use App\Models\ProblemIssue;
use App\Models\User;
use App\Modules\Issues\IssueChange;
use App\Modules\Issues\IssueException;
use App\Modules\Issues\IssueService;
use App\Modules\Issues\Jobs\UpdateIssue;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Issues\IssueFixtures;

beforeEach(function () {
    Http::preventStrayRequests();
    $this->environment = IssueFixtures::environment();
    $this->problem = IssueFixtures::problem($this->environment);
    IssueFixtures::issue($this->problem);
    $project = $this->environment->project;
    $owner = User::factory()->create();
    $project->workspace->memberships()->create(['user_id' => $owner->id, 'role' => MemberRole::Owner]);
    $this->actingAs($owner);
    $this->url = "/api/v1/workspaces/{$project->workspace->slug}/projects/{$project->slug}/issue-connection";
});

it('unlinks the issues of the earlier place and keeps their links in the history', function (string $type, array $config) {
    $this->putJson($this->url, ['type' => $type, 'config' => $config])->assertOk();

    expect(ProblemIssue::query()->count())->toBe(0)
        ->and(ProblemActivity::query()->where('problem_id', $this->problem->id)->sole())
        ->type->toBe(ProblemActivityType::IssueUnlinked)
        ->data->toBe(['url' => 'https://git.example.com/team/shop/-/issues/7', 'externalId' => '7']);
})->with([
    'other project' => ['gitlab', [...IssueFixtures::GITLAB, 'project' => 'elsewhere/private', 'token' => null]],
    'other address' => ['gitlab', [...IssueFixtures::GITLAB, 'baseUrl' => 'https://other.example.com']],
    'other type' => ['github', IssueFixtures::GITHUB],
]);

it('keeps the links while the place stays the same', function () {
    $config = [...IssueFixtures::GITLAB, 'baseUrl' => 'https://git.example.com/', 'token' => null, 'fixRef' => 'main'];
    $this->putJson($this->url, ['type' => 'gitlab', 'config' => $config, 'isEnabled' => false])->assertOk();

    expect(ProblemIssue::query()->count())->toBe(1)->and(ProblemActivity::query()->count())->toBe(0);
});

it('never acts on an issue of the new repository that has the same number', function () {
    $this->putJson($this->url, ['type' => 'gitlab', 'config' => [...IssueFixtures::GITLAB, 'project' => 'elsewhere/private', 'token' => null]])->assertOk();
    Http::fake(['*' => Http::response([...IssueFixtures::gitLabIssue(), 'iid' => 1])]);

    UpdateIssue::dispatchSync($this->problem->id, IssueChange::Reopened);

    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request) => $request->method() === 'POST' && str_ends_with($request->url(), 'elsewhere%2Fprivate/issues'));
});

it('asks for the token again when the address changes', function () {
    $answer = $this->putJson($this->url, ['type' => 'gitlab', 'config' => [...IssueFixtures::GITLAB, 'baseUrl' => 'https://other.example.com', 'token' => null]])
        ->assertJsonValidationErrorFor('config.token');

    expect($answer->getContent())->not->toContain('gitlab-token')
        ->and(IssueConnection::query()->sole()->config)->toBe(IssueFixtures::GITLAB)
        ->and(ProblemIssue::query()->count())->toBe(1);
});

it('asks for an optional secret again as well', function () {
    IssueConnection::query()->sole()->update(['config' => [...IssueFixtures::GITLAB, 'fixTriggerToken' => 'trigger']]);

    $this->putJson($this->url, ['type' => 'gitlab', 'config' => [...IssueFixtures::GITLAB, 'baseUrl' => 'https://other.example.com', 'fixTriggerToken' => null]])
        ->assertJsonValidationErrorFor('config.fixTriggerToken');
});

it('keeps the links in the history when the connection is removed', function () {
    $this->deleteJson($this->url)->assertNoContent();

    expect(ProblemActivity::query()->sole()->type)->toBe(ProblemActivityType::IssueUnlinked)
        ->and(ProblemIssue::query()->count() + IssueConnection::query()->count())->toBe(0);
});

it('links no issue that was created while the connection moved', function () {
    $problem = Problem::query()->findOrFail(IssueFixtures::problem($this->environment)->id);
    Http::fake(function () {
        $connection = IssueConnection::query()->sole();
        $connection->update(['config' => [...$connection->config, 'project' => 'elsewhere/private']]);

        return Http::response([...IssueFixtures::gitLabIssue(), 'iid' => 8], 201);
    });

    expect(fn () => app(IssueService::class)->create($problem))->toThrow(IssueException::class, 'changed');
    expect($problem->issue()->exists())->toBeFalse()
        ->and($problem->activities()->sole()->type)->toBe(ProblemActivityType::IssueUnlinked);
});
