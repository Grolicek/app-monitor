<?php

declare(strict_types=1);

use App\Models\Channel;
use App\Models\Environment;
use App\Models\Event;
use App\Models\Export;
use App\Models\IssueConnection;
use App\Models\Problem;
use App\Models\Project;
use App\Models\Service;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Api\Office;

beforeEach(function () {
    $this->office = Office::open();
    $this->actingAs($this->office->user);
});

it('manages projects', function () {
    $body = ['name' => 'New Shop', 'platform' => 'laravel', 'observeOnly' => true];
    $this->postJson($this->office->url('projects'), $body)->assertCreated()->assertJsonPath('data.slug', 'new-shop')->assertJsonPath('data.environments', []);
    $this->postJson($this->office->url('projects'), $body)->assertJsonPath('data.slug', 'new-shop-2');
    $this->postJson($this->office->url('projects'), ['name' => '日本', 'platform' => 'node'])->assertCreated();
    $this->postJson($this->office->url('projects'), ['platform' => 'node'])->assertJsonValidationErrorFor('name');

    $this->patchJson($this->office->url('projects/new-shop'), ['observeOnly' => false])
        ->assertOk()->assertJsonPath('data.observeOnly', false)->assertJsonPath('data.name', 'New Shop')->assertJsonPath('data.slug', 'new-shop');
    $this->deleteJson($this->office->url('projects/new-shop'))->assertNoContent();
    $this->getJson($this->office->url('projects/new-shop'))->assertNotFound();
});

it('shows the token of an environment once', function () {
    $created = $this->postJson($this->office->url('projects/office-shop/environments'), ['name' => 'Staging', 'isProduction' => false])->assertCreated()->json('data');
    $environment = Environment::query()->findOrFail($created['environmentId']);

    expect($environment->token_hash)->toBe(Environment::hashToken($created['token']))
        ->and($created['tokenHint'])->toBe(substr($created['token'], -4));
    $this->getJson($this->office->url("environments/{$environment->id}"))->assertOk()->assertJsonMissingPath('data.token')->assertJsonMissingPath('data.tokenHash');

    $renewed = $this->postJson($this->office->url("environments/{$environment->id}/token"))->assertOk()->json('data.token');
    expect($renewed)->not->toBe($created['token'])->and($environment->refresh()->token_hash)->toBe(Environment::hashToken($renewed));
});

it('stops a renewed token at the intake at once', function () {
    $old = $this->postJson($this->office->url("environments/{$this->office->environment->id}/token"))->json('data.token');
    $send = fn (string $token) => $this->postJson('/api/v1/ingest/heartbeat', ['service' => 'Worker'], ['Authorization' => "Bearer {$token}"]);
    $send($old)->assertAccepted();
    $new = $this->postJson($this->office->url("environments/{$this->office->environment->id}/token"))->json('data.token');

    $send($old)->assertUnauthorized();
    $send($new)->assertAccepted();
});

it('changes limits, quiet time and removes an environment with its data', function () {
    $environment = $this->office->environment;
    $url = $this->office->url("environments/{$environment->id}");

    $this->patchJson($url, ['limits' => ['silence_minutes' => 7, 'queue_warning_seconds' => null, 'task_late_minutes' => 5]])
        ->assertOk()->assertJsonPath('data.limits', ['silence_minutes' => 7])->assertJsonPath('data.defaultLimits.silence_minutes', 3);
    $this->patchJson($url, ['limits' => ['unknown' => 7]])->assertUnprocessable();
    $this->patchJson($url, ['limits' => ['silence_minutes' => 'x']])->assertUnprocessable();

    $this->postJson("{$url}/quiet", ['minutes' => 30])->assertOk()->assertJsonPath('data.quietUntil', fn ($time) => $time !== null);
    $this->postJson("{$url}/quiet", ['minutes' => 0])->assertOk()->assertJsonPath('data.quietUntil', null);

    Event::query()->create(['environment_id' => $environment->id, 'type' => 'request', 'group_hash' => 'a', 'name' => 'a', 'occurred_at' => now()]);
    Problem::factory()->for($environment)->create();
    $this->deleteJson($url)->assertNoContent();
    expect(Environment::query()->count() + Event::query()->count() + Problem::query()->count())->toBe(0);
});

it('keeps dependencies inside an environment and free of circles', function () {
    [$web, $worker, $database] = Service::factory()->count(3)->for($this->office->environment)->create();
    $foreign = Service::factory()->create();
    $change = fn (Service $service, array $body) => $this->patchJson($this->office->url("services/{$service->id}"), $body);

    $change($web, ['dependsOn' => [$worker->id]])->assertOk()->assertJsonPath('data.dependsOn', [$worker->id]);
    $change($worker, ['dependsOn' => [$database->id], 'expectedEverySeconds' => 120, 'name' => 'Queue worker'])
        ->assertOk()->assertJsonPath('data.expectedEverySeconds', 120)->assertJsonPath('data.name', 'Queue worker');
    $change($database, ['dependsOn' => [$web->id]])->assertJsonValidationErrorFor('dependsOn');
    $change($web, ['dependsOn' => [$web->id]])->assertJsonValidationErrorFor('dependsOn');
    $change($web, ['dependsOn' => [$foreign->id]])->assertJsonValidationErrorFor('dependsOn');
    $change($worker, ['expectedEverySeconds' => null])->assertJsonPath('data.expectedEverySeconds', null)->assertJsonPath('data.dependsOn', [$database->id]);
    $this->deleteJson($this->office->url("services/{$web->id}"))->assertNoContent();
});

it('manages checks', function () {
    $url = $this->office->url("environments/{$this->office->environment->id}/checks");
    $check = $this->postJson($url, ['type' => 'http', 'name' => 'Home', 'config' => ['url' => 'https://example.com', 'unknown' => 1], 'intervalSeconds' => 60])
        ->assertCreated()->assertJsonPath('data.config', ['url' => 'https://example.com'])->json('data');

    $this->getJson($url)->assertJsonPath('data.0', $check);
    $this->postJson($url, ['type' => 'http', 'name' => 'Home', 'config' => ['url' => 'no']])->assertJsonValidationErrorFor('config.url');
    $this->postJson($url, ['type' => 'wrong', 'name' => 'Home'])->assertJsonValidationErrorFor('type');
    $this->patchJson($this->office->url("checks/{$check['id']}"), ['serviceId' => Service::factory()->create()->id])->assertJsonValidationErrorFor('serviceId');
    $this->patchJson($this->office->url("checks/{$check['id']}"), ['isEnabled' => false])->assertOk()->assertJsonPath('data.isEnabled', false);
    $this->deleteJson($this->office->url("checks/{$check['id']}"))->assertNoContent();
});

it('never returns the secret of a channel and keeps it when null is sent', function () {
    $secret = 'a-very-secret-value-of-the-hook';
    $answer = $this->postJson($this->office->url('channels'), [
        'type' => 'webhook', 'name' => 'Hook', 'minimumSeverity' => 'critical', 'projectIds' => [$this->office->project->id],
        'config' => ['url' => 'https://hooks.example.com/a', 'secret' => $secret],
    ])->assertCreated();
    $id = $answer->json('data.id');
    expect($answer->getContent())->not->toContain($secret)->and($answer->json('data.config.secret'))->toBeNull();

    $this->patchJson($this->office->url("channels/{$id}"), ['config' => ['url' => 'https://hooks.example.com/b', 'secret' => null]])->assertOk()->assertJsonPath('data.config.url', 'https://hooks.example.com/b');
    expect(Channel::query()->sole()->config)->toBe(['url' => 'https://hooks.example.com/b', 'secret' => $secret])
        ->and(Channel::query()->toBase()->value('config'))->not->toContain($secret);

    $this->postJson($this->office->url('channels'), ['type' => 'webhook', 'name' => 'Hook', 'config' => ['url' => 'https://hooks.example.com/a', 'secret' => null]])
        ->assertJsonValidationErrorFor('config.secret');
    $this->patchJson($this->office->url("channels/{$id}"), ['projectIds' => [Project::factory()->create()->id]])->assertJsonValidationErrorFor('projectIds');
});

it('tests a channel', function () {
    $channel = $this->office->workspace->channels()->create([
        'type' => 'webhook', 'name' => 'Hook', 'config' => ['url' => 'https://hooks.example.com/a', 'secret' => str_repeat('s', 20)],
    ]);
    Http::fakeSequence('hooks.example.com/*')->push('', 200)->push('', 500)->whenEmpty(Http::response('', 500));

    $this->postJson($this->office->url("channels/{$channel->id}/test"))->assertNoContent();
    $reason = $this->postJson($this->office->url("channels/{$channel->id}/test"))->assertJsonValidationErrorFor('channel')->json('errors.channel.0');
    $this->getJson($this->office->url('channels'))->assertJsonPath('data.0.lastError', $reason);
});

it('connects an issue tracker without revealing its token', function () {
    $url = $this->office->url('projects/office-shop/issue-connection');
    $this->getJson($url)->assertOk()->assertExactJson(['data' => null]);
    $config = ['baseUrl' => 'https://gitlab.example.com', 'project' => 'shop/web', 'token' => 'glpat-secret'];

    $answer = $this->putJson($url, ['type' => 'gitlab', 'config' => $config])->assertOk()->assertJsonPath('data.config.token', null);
    expect($answer->getContent())->not->toContain('glpat-secret');
    $this->putJson($url, ['type' => 'gitlab', 'config' => [...$config, 'project' => 'shop/api', 'token' => null], 'isEnabled' => false])->assertOk();
    expect(IssueConnection::query()->sole()->config)->toMatchArray(['project' => 'shop/api', 'token' => 'glpat-secret']);

    $this->putJson($url, ['type' => 'github', 'config' => ['repository' => 'shop/web', 'token' => null]])->assertJsonValidationErrorFor('config.token');
    $this->deleteJson($url)->assertNoContent();
    $this->getJson($url)->assertExactJson(['data' => null]);
});

it('manages exports of own places only', function () {
    $created = $this->postJson($this->office->url('exports'), ['type' => 'zabbix', 'name' => 'Zabbix', 'config' => ['projectIds' => [$this->office->project->id]]])
        ->assertCreated()->json('data');
    expect(Export::query()->sole()->token_hash)->toBe(hash('sha256', $created['token']));

    $renewed = $this->postJson($this->office->url("exports/{$created['id']}/token"))->assertOk()->json('data.token');
    expect($renewed)->not->toBe($created['token']);
    $this->getJson($this->office->url('exports'))->assertJsonMissingPath('data.0.token')->assertJsonPath('data.0.tokenHint', substr($renewed, -4));

    foreach (['projectIds' => Project::factory()->create()->id, 'environmentIds' => Environment::factory()->create()->id] as $field => $id) {
        $this->patchJson($this->office->url("exports/{$created['id']}"), ['config' => [$field => [$id]]])->assertJsonValidationErrorFor("config.{$field}");
    }

    $this->deleteJson($this->office->url("exports/{$created['id']}"))->assertNoContent();
});

it('changes the settings of the workspace', function () {
    $this->getJson($this->office->url('settings'))->assertExactJson(['data' => [
        'name' => $this->office->workspace->name, 'locale' => 'en', 'timezone' => 'UTC', 'digestTime' => '08:00',
    ]]);
    $this->patchJson($this->office->url('settings'), ['locale' => 'sk', 'timezone' => 'Europe/Bratislava', 'digestTime' => '07:30'])
        ->assertOk()->assertJsonPath('data.timezone', 'Europe/Bratislava')->assertJsonPath('data.digestTime', '07:30');
    expect($this->office->workspace->refresh()->settings['digestTime'])->toBe('07:30');
    $this->patchJson($this->office->url('settings'), ['timezone' => 'Mars/Base', 'digestTime' => '25:00', 'locale' => 'xx'])->assertJsonValidationErrors(['timezone', 'digestTime', 'locale']);
});

it('describes the forms of all modules', function () {
    $modules = $this->getJson($this->office->url('modules'))->assertOk()->json('data');
    $field = fn (string $group, string $key, string $name) => collect(collect($modules[$group])->firstWhere('key', $key)['fields'])->firstWhere('name', $name);

    expect(array_keys($modules))->toBe(['channels', 'checks', 'issueTrackers', 'exporters'])
        ->and($field('channels', 'mail', 'addresses'))->toBe(['name' => 'addresses', 'type' => 'email_list', 'required' => true])
        ->and($field('channels', 'webhook', 'secret')['type'])->toBe('secret')
        ->and($field('checks', 'http', 'url')['type'])->toBe('url')
        ->and($field('checks', 'http', 'expectedStatus'))->toMatchArray(['type' => 'number', 'default' => 200, 'required' => false])
        ->and($field('issueTrackers', 'gitlab', 'token')['type'])->toBe('secret')
        ->and($field('issueTrackers', 'gitlab', 'fixTriggerToken')['type'])->toBe('secret')
        ->and($field('exporters', 'zabbix', 'projectIds')['type'])->toBe('project_list')
        ->and($field('exporters', 'zabbix', 'includeQueues')['type'])->toBe('boolean');
});
