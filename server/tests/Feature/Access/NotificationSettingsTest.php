<?php

declare(strict_types=1);

use App\Core\Enums\MemberRole;
use App\Models\Membership;
use App\Models\Project;
use Tests\Feature\Api\Office;

const MAIL_OFF = ['isEnabled' => false, 'minimumSeverity' => 'warning', 'projectIds' => null];

beforeEach(function () {
    $this->office = Office::open();
    $this->second = Project::factory()->for($this->office->workspace)->create();
    $this->actingAs($this->office->user);
    $this->member = $this->office->limited([$this->office->project, $this->second], ['role' => MemberRole::Viewer]);
    $this->change = fn (array $body) => $this->patchJson($this->office->url("members/{$this->member->id}"), $body);
    $this->mine = fn (array $body) => $this->patchJson($this->office->url('notifications/mine'), $body);
});

it('lets every member change the own mail and nobody else see it', function () {
    $this->actingAs($this->member->user);
    $this->getJson($this->office->url('notifications/mine'))->assertExactJson(['data' => [...MAIL_OFF, 'email' => $this->member->user->email, 'isMailReady' => false]]);

    config(['mail.default' => 'smtp']);
    ($this->mine)(['isEnabled' => true, 'minimumSeverity' => 'critical', 'projectIds' => [$this->second->id]])
        ->assertOk()->assertExactJson(['data' => ['isEnabled' => true, 'minimumSeverity' => 'critical', 'projectIds' => [$this->second->id], 'email' => $this->member->user->email, 'isMailReady' => true]]);
    ($this->mine)(['minimumSeverity' => 'warning'])->assertJsonPath('data.isEnabled', true)->assertJsonPath('data.projectIds', [$this->second->id]);
    $stored = ['isEnabled' => true, 'minimumSeverity' => 'warning', 'projectIds' => [$this->second->id]];
    $row = fn (): array => collect($this->getJson($this->office->url('members'))->json('data'))->firstWhere('id', $this->member->id)['notifications'];

    expect($row())->toBe($stored);
    $this->actingAs($this->office->user);
    expect($row())->toBe($stored);
    $this->actingAs($this->office->member(MemberRole::Member));
    expect($row())->toBe(MAIL_OFF);
});

it('refuses projects that the person cannot see', function () {
    $hidden = Project::factory()->for($this->office->workspace)->create();
    ($this->change)(['notifications' => ['isEnabled' => true, 'projectIds' => [$hidden->id]]])->assertJsonValidationErrorFor('notifications.projectIds');
    ($this->change)(['projectIds' => [$this->second->id], 'notifications' => ['projectIds' => [$this->office->project->id]]])->assertJsonValidationErrorFor('notifications.projectIds');
    ($this->mine)(['projectIds' => [Office::open('other')->project->id]])->assertJsonValidationErrorFor('projectIds');
    $this->actingAs($this->member->user);
    ($this->mine)(['isEnabled' => true, 'projectIds' => [$hidden->id]])->assertJsonValidationErrorFor('projectIds');
    ($this->mine)(['minimumSeverity' => 'loud'])->assertJsonValidationErrorFor('minimumSeverity');

    expect($this->member->refresh())->is_notified->toBeFalse()->visibleProjectIds()->toHaveCount(2);
});

it('stores the settings with an invitation and with a change of access', function () {
    $settings = ['isEnabled' => true, 'minimumSeverity' => 'critical', 'projectIds' => [$this->second->id]];
    $this->postJson($this->office->url('members'), ['name' => 'New', 'email' => 'new@example.com', 'role' => 'member', 'projectIds' => [$this->second->id], 'notifications' => $settings])
        ->assertCreated()->assertJsonPath('data.notifications', $settings);
    ($this->change)(['notifications' => $settings])->assertOk()->assertJsonPath('data.notifications', $settings);
});

it('drops lost projects and turns off mail that has none left', function () {
    ($this->change)(['notifications' => ['isEnabled' => true, 'projectIds' => [$this->office->project->id, $this->second->id]]])->assertOk();

    ($this->change)(['projectIds' => [$this->second->id]])->assertJsonPath('data.notifications', ['isEnabled' => true, 'minimumSeverity' => 'warning', 'projectIds' => [$this->second->id]]);
    ($this->change)(['projectIds' => [$this->office->project->id]])->assertJsonPath('data.notifications', ['isEnabled' => false, 'minimumSeverity' => 'warning', 'projectIds' => []]);
    ($this->change)(['projectIds' => null])->assertJsonPath('data.notifications.isEnabled', false);
    expect(Membership::query()->findOrFail($this->member->id)->is_notified)->toBeFalse();
});

it('keeps the settings of a blocked person for later', function () {
    ($this->change)(['notifications' => ['isEnabled' => true, 'projectIds' => [$this->second->id]]])->assertOk();
    ($this->change)(['isBlocked' => true])->assertOk();
    ($this->change)(['isBlocked' => false])->assertJsonPath('data.notifications.isEnabled', true)->assertJsonPath('data.notifications.projectIds', [$this->second->id]);
});
