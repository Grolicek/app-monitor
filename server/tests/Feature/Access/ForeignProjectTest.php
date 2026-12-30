<?php

declare(strict_types=1);

use App\Core\Enums\MemberRole;
use App\Core\Enums\ProblemActivityType;
use App\Core\Enums\ServiceStatus;
use App\Core\Enums\Severity;
use App\Models\Environment;
use App\Models\Event;
use App\Models\Problem;
use App\Models\Project;
use App\Models\Service;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route as Router;
use Tests\Feature\Api\Office;

/** Parameters that lead to one project. A new parameter fails the walk until somebody decides where it belongs. */
const PROJECT_PARAMETERS = ['{project}', '{environment}', '{problem}', '{service}', '{event}', '{check}'];

/** Parameters that belong to the whole workspace and are open to owners only. */
const OWNER_PARAMETERS = ['{channel}', '{export}', '{membership}', '{session}'];

/** @return list<array{method: string, uri: string}> */
function routesOfWorkspace(): array
{
    $routes = array_filter(iterator_to_array(Router::getRoutes()), fn (Route $route): bool => str_starts_with($route->uri(), 'api/v1/workspaces/{workspace}'));

    return array_values(array_map(fn (Route $route): array => [
        'method' => $route->methods()[0],
        'uri' => str_replace('{workspace}', 'office', $route->uri()),
    ], $routes));
}

/** @return array<string, int|string> One record of every kind, by route parameter. */
function fillProject(Project $project, string $word, ?Problem $linked = null): array
{
    $environment = $project->environments()->first() ?? Environment::factory()->for($project)->create(['name' => "{$word} place"]);
    $environment->update(['last_event_at' => now(), 'current_release' => "{$word}-1"]);
    $service = Service::factory()->for($environment)->create(['name' => "{$word} service", 'status' => ServiceStatus::Silent]);
    $problem = Problem::factory()->for($environment)->create([
        'title' => "{$word} problem", 'severity' => Severity::Critical, 'service_id' => $service->id, 'kind' => 'server_errors',
        'context' => ['message' => "{$word} message"], 'parent_id' => $linked?->id,
    ]);
    Problem::factory()->for($environment)->create(['title' => "{$word} child", 'parent_id' => $problem->id, 'severity' => Severity::Warning]);
    Problem::factory()->for($environment)->create(['title' => "{$word} warning"]);
    $problem->activities()->create(['type' => ProblemActivityType::Commented, 'data' => ['text' => "{$word} comment"], 'created_at' => now()]);
    $connection = $project->issueConnection()->create(['type' => 'gitlab', 'config' => ['baseUrl' => 'https://gitlab.example.com', 'project' => $word, 'token' => 'x']]);
    $problem->issue()->create(['issue_connection_id' => $connection->id, 'external_id' => '7', 'url' => "https://gitlab.example.com/{$word}/7", 'is_open' => true]);
    $environment->releases()->create(['version' => "{$word}-1", 'deployed_at' => now()]);
    $environment->queues()->create(['connection' => 'redis', 'name' => "{$word} queue", 'waiting' => 5, 'measured_at' => now()]);
    $environment->scheduledTasks()->create(['group_hash' => 'a', 'name' => "{$word} task", 'cron' => '* * * * *', 'timezone' => 'UTC']);

    foreach (['minute', 'hour'] as $resolution) {
        DB::table('metric_buckets')->insert([
            'environment_id' => $environment->id, 'type' => 'request', 'group_hash' => '', 'resolution' => $resolution, 'name' => $word,
            'starts_at' => now()->startOfHour(), 'count' => 9, 'failures' => 4, 'duration_sum_us' => 9, 'histogram' => '{}',
        ]);
    }

    return [
        '{project}' => $project->slug,
        '{environment}' => $environment->id,
        '{problem}' => $problem->id,
        '{service}' => $service->id,
        '{event}' => Event::query()->create([
            'environment_id' => $environment->id, 'type' => 'request', 'group_hash' => 'a', 'name' => "{$word} event", 'occurred_at' => now(), 'trace_id' => 'shared-trace',
        ])->id,
        '{check}' => $environment->checks()->create(['type' => 'http', 'name' => "{$word} check", 'config' => ['url' => 'https://example.com']])->id,
    ];
}

beforeEach(function () {
    config(['app.debug' => false]);
    $this->travelTo('2026-05-05 10:30:20');
    $this->office = Office::open();
});

it('answers 404 for every record of a project that the member does not see', function (MemberRole $role) {
    $foreign = fillProject(Project::factory()->for($this->office->workspace)->create(), 'Hidden');
    $own = fillProject($this->office->project, 'Own');
    $rest = array_fill_keys(OWNER_PARAMETERS, 1);
    $rest['{channel}'] = $this->office->workspace->channels()->create(['type' => 'webhook', 'name' => 'Hook', 'config' => []])->id;
    $rest['{export}'] = $this->office->workspace->exports()->create(['type' => 'zabbix', 'name' => 'Z', 'token_hash' => 'x', 'token_hint' => 'x'])->id;
    $rest['{session}'] = str_repeat('a', 32);
    $rest['{membership}'] = $this->office->membershipOf($this->office->user)->id;
    $this->actingAs($this->office->limited([$this->office->project], ['role' => $role])->user);
    $walked = ['GET' => 0, 'other' => 0];

    foreach (routesOfWorkspace() as ['method' => $method, 'uri' => $uri]) {
        preg_match_all('/\{\w+\}/', $uri, $match);

        if ($match[0] === []) {
            continue;
        }

        $label = "{$method} {$uri}";
        expect(array_diff($match[0], PROJECT_PARAMETERS, OWNER_PARAMETERS))->toBe([], "{$label} has a parameter that this test does not know");

        if (array_intersect($match[0], OWNER_PARAMETERS) !== []) {
            expect($this->json($method, strtr($uri, $rest))->status())->toBe(403, $label);

            continue;
        }

        $answer = $this->json($method, strtr($uri, $foreign));
        $unknown = $this->json($method, preg_replace('/\{\w+\}/', '999999', $uri));
        expect($answer->status())->toBe(404, $label)->and($answer->getContent())->toBe($unknown->getContent(), $label);

        if ($method === 'GET') {
            expect($this->json($method, strtr($uri, $own))->status())->toBeIn([200, 403], $label);
        }

        $walked[$method === 'GET' ? 'GET' : 'other']++;
    }

    expect($walked['GET'])->toBeGreaterThan(11)->and($walked['other'])->toBeGreaterThan(20);
})->with([MemberRole::Member, MemberRole::Viewer]);

it('answers every reading path as if the other project did not exist', function () {
    $own = fillProject($this->office->project, 'Own');
    $ownProblem = Problem::query()->findOrFail($own['{problem}']);
    $member = $this->office->limited([$this->office->project]);
    $paths = array_column(array_filter(routesOfWorkspace(), fn (array $route): bool => $route['method'] === 'GET'), 'uri');
    $paths = [...array_map(fn (string $uri): string => strtr($uri, $own), $paths), ...array_map($this->office->url(...), [
        'problems?state=all&search=problem', 'problems?state=all&search=Hidden', 'problems?state=all&project=hidden', 'problems?severity=critical', 'problems?owner=me',
    ])];
    $paths = array_filter($paths, fn (string $path): bool => ! str_contains($path, '{'));
    $read = function () use ($member, $paths): array {
        Cache::flush();
        $this->actingAs($member->user);

        return array_combine($paths, array_map(fn (string $path): string => $this->getJson($path)->getContent(), $paths));
    };
    $before = $read();
    expect(count($before))->toBeGreaterThan(20);

    $hidden = fillProject(Project::factory()->for($this->office->workspace)->create(['slug' => 'hidden', 'name' => 'Hidden project']), 'Hidden', $ownProblem);
    Service::query()->findOrFail($own['{service}'])->dependencies()->attach($hidden['{service}']);

    foreach ($read() as $path => $answer) {
        expect($answer)->toBe($before[$path], $path)->and($answer)->not->toContain('Hidden');
    }

    $this->actingAs($this->office->user);
    Cache::flush();
    $this->getJson($this->office->url('overview'))->assertJsonPath('data.counts.environments', 2);
});

it('hides the environment of a foreign project behind the filter of problems', function () {
    $hidden = fillProject(Project::factory()->for($this->office->workspace)->create(['slug' => 'hidden']), 'Hidden');
    $this->actingAs($this->office->limited([$this->office->project])->user);

    foreach (["environment={$hidden['{environment}']}", 'project=hidden', 'environment=999999', 'project=nothing'] as $filter) {
        $this->getJson($this->office->url("problems?state=all&{$filter}"))->assertOk()->assertJsonPath('data', [])->assertJsonPath('meta.counts.unresolved', 0);
    }
});

it('never mixes the overview of people with different access', function () {
    $second = Project::factory()->for($this->office->workspace)->create();
    Environment::factory()->for($second)->create();
    $count = fn ($user): int => $this->actingAs($user)->getJson($this->office->url('overview'))->assertOk()->json('data.counts.environments');
    $limited = $this->office->limited([$this->office->project]);

    expect($count($this->office->user))->toBe(2)
        ->and($count($limited->user))->toBe(1)
        ->and($count($this->office->limited([])->user))->toBe(0)
        ->and($count($this->office->user))->toBe(2);

    $limited->projects()->attach($second->id);
    expect($count($limited->user))->toBe(2);
});

it('shows nothing to a member without a project', function () {
    fillProject($this->office->project, 'Hidden');
    $this->actingAs($this->office->limited([])->user);

    $this->getJson($this->office->url('projects'))->assertOk()->assertJsonPath('data', []);
    $this->getJson($this->office->url('problems'))->assertOk()->assertJsonPath('data', []);
    $this->getJson($this->office->url('overview'))->assertOk()->assertJsonPath('data.status', 'unknown')->assertJsonPath('data.releases', []);
});
