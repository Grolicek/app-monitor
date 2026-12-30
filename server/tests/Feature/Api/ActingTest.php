<?php

declare(strict_types=1);

use App\Models\Problem;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Api\Office;

beforeEach(function () {
    $this->office = Office::open();
    $this->actingAs($this->office->user);
    $this->problem = Problem::factory()->for($this->office->environment)->create();
    $this->act = fn (string $action, array $body = []) => $this->postJson($this->office->url("problems/{$this->problem->id}/{$action}"), $body);
});

it('answers every action with the fresh problem', function () {
    ($this->act)('acknowledge')->assertOk()->assertJsonPath('data.state', 'acknowledged');
    ($this->act)('mute', ['minutes' => 60])->assertOk()->assertJsonPath('data.state', 'muted')->assertJsonPath('data.mutedUntil', fn ($time) => $time !== null);
    ($this->act)('mute', ['minutes' => null])->assertOk()->assertJsonPath('data.mutedUntil', null);
    ($this->act)('unmute')->assertOk()->assertJsonPath('data.state', 'acknowledged');
    ($this->act)('resolve')->assertOk()->assertJsonPath('data.state', 'resolved');
    ($this->act)('reopen')->assertOk()->assertJsonPath('data.state', 'open');
    ($this->act)('comment', ['text' => 'Looking at it'])->assertOk()->assertJsonPath('data.activities.6.data.text', 'Looking at it');
});

it('assigns members only', function () {
    ($this->act)('assign', ['userId' => $this->office->user->id])->assertOk()->assertJsonPath('data.owner.id', $this->office->user->id);
    ($this->act)('assign', ['userId' => User::factory()->create()->id])->assertJsonValidationErrorFor('userId');
    ($this->act)('assign', ['userId' => null])->assertOk()->assertJsonPath('data.owner', null);
    ($this->act)('assign')->assertJsonValidationErrorFor('userId');
});

it('checks the input of actions', function () {
    ($this->act)('mute', ['minutes' => 0])->assertJsonValidationErrorFor('minutes');
    ($this->act)('comment', ['text' => ''])->assertJsonValidationErrorFor('text');
});

it('creates an issue and explains why it cannot', function () {
    ($this->act)('issue')->assertJsonValidationErrorFor('issue');
    ($this->act)('fix')->assertJsonValidationErrorFor('fix');

    $this->putJson($this->office->url('projects/office-shop/issue-connection'), [
        'type' => 'gitlab', 'config' => ['baseUrl' => 'https://gitlab.example.com', 'project' => 'shop/web', 'token' => 'glpat-secret'],
    ])->assertOk();
    $this->getJson($this->office->url("problems/{$this->problem->id}"))->assertJsonPath('data.can.createIssue', true);
    Http::fake(['gitlab.example.com/*' => Http::response(['iid' => 7, 'web_url' => 'https://gitlab.example.com/shop/web/-/issues/7', 'state' => 'opened'], 201)]);

    ($this->act)('issue')
        ->assertOk()
        ->assertJsonPath('data.issue', ['url' => 'https://gitlab.example.com/shop/web/-/issues/7', 'externalId' => '7', 'isOpen' => true])
        ->assertJsonPath('data.can.createIssue', false);
});
