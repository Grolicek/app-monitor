<?php

declare(strict_types=1);

use App\Core\Enums\MemberRole;
use App\Models\Event;
use App\Models\Membership;
use App\Models\Problem;
use App\Models\Service;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Router;
use Tests\Feature\Api\Office;

/** @return array<string, string> Method and address template of every workspace route. */
function workspaceRoutes(): array
{
    $routes = [];

    foreach (Router::getRoutes() as $route) {
        /** @var Route $route */
        if (str_starts_with($route->uri(), 'api/v1/workspaces/{workspace}')) {
            $method = $route->methods()[0];
            $routes["{$method} {$route->uri()}"] = $method;
        }
    }

    return $routes;
}

/** @return array<string, int|string> */
function recordsOf(Office $office): array
{
    $environment = $office->environment;
    $secret = ['token_hash' => hash('sha256', $office->workspace->slug), 'token_hint' => 'hint'];

    return [
        '{project}' => $office->project->slug,
        '{environment}' => $environment->id,
        '{problem}' => Problem::factory()->for($environment)->create()->id,
        '{service}' => Service::factory()->for($environment)->create()->id,
        '{event}' => Event::query()->create([
            'environment_id' => $environment->id, 'type' => 'request', 'group_hash' => 'a', 'name' => 'a', 'occurred_at' => now(),
        ])->id,
        '{check}' => $environment->checks()->create(['type' => 'http', 'name' => 'Home', 'config' => ['url' => 'https://example.com']])->id,
        '{channel}' => $office->workspace->channels()->create(['type' => 'webhook', 'name' => 'Hook', 'config' => ['url' => 'https://example.com', 'secret' => 'x']])->id,
        '{export}' => $office->workspace->exports()->create(['type' => 'zabbix', 'name' => 'Zabbix', ...$secret])->id,
        '{membership}' => Membership::query()->where('workspace_id', $office->workspace->id)->value('id'),
        '{session}' => str_repeat('a', 32),
    ];
}

it('answers 401 to a guest on every route', function () {
    Office::open();

    foreach (workspaceRoutes() as $route => $method) {
        $uri = str_replace('{workspace}', 'office', explode(' ', $route)[1]);
        expect($this->json($method, preg_replace('/\{\w+\}/', '1', $uri))->status())->toBe(401, $route);
    }
});

it('hides a workspace from people who are not members', function () {
    Office::open();
    $this->actingAs(Office::open('other')->user);

    foreach (workspaceRoutes() as $route => $method) {
        $uri = str_replace('{workspace}', 'office', explode(' ', $route)[1]);
        expect($this->json($method, preg_replace('/\{\w+\}/', '1', $uri))->status())->toBe(404, $route);
    }
});

it('answers 404 for every record of another workspace', function () {
    $records = recordsOf(Office::open('foreign'));
    $office = Office::open();
    $this->actingAs($office->user);
    $tested = 0;

    foreach (workspaceRoutes() as $route => $method) {
        $uri = str_replace('{workspace}', 'office', explode(' ', $route)[1]);

        if (! str_contains($uri, '{')) {
            continue;
        }

        expect($this->json($method, strtr($uri, $records))->status())->toBe(404, $route);
        $tested++;
    }

    expect($tested)->toBeGreaterThan(35);

    foreach (['abc', '0', '99999999999999999999', '1%20or%201=1'] as $id) {
        $this->getJson($office->url("problems/{$id}"))->assertNotFound();
    }
});

it('lets every role do only its part', function () {
    $office = Office::open();
    $records = recordsOf($office);
    $statuses = [];

    foreach ([MemberRole::Viewer, MemberRole::Member] as $role) {
        $this->actingAs($office->member($role));

        foreach (workspaceRoutes() as $route => $method) {
            $uri = strtr(str_replace('{workspace}', 'office', explode(' ', $route)[1]), $records);
            $statuses[$role->value][$route] = $this->json($method, $uri)->status();
        }
    }

    foreach ($statuses['viewer'] as $route => $status) {
        $isReading = str_starts_with($route, 'GET') && preg_match('#/(directory/people|members/\{membership\}|audit|channels|exports|health|issue-connection)$#', $route) !== 1;
        $isOwnSetting = str_ends_with($route, '/notifications/mine');
        expect($status)->toBe($isReading || $isOwnSetting ? 200 : 403, "viewer {$route}");
    }

    foreach ($statuses['member'] as $route => $status) {
        $isActing = str_starts_with($route, 'POST') && str_contains($route, '/problems/');
        $isAllowed = $statuses['viewer'][$route] === 200 || $isActing;
        expect($status === 403)->toBe(! $isAllowed, "member {$route} answered {$status}");
    }
});
