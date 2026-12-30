<?php

declare(strict_types=1);

use App\Core\Enums\MemberRole;
use App\Models\Environment;
use App\Models\Membership;
use App\Models\Problem;
use App\Models\Project;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Api\Office;

beforeEach(function () {
    $this->travelTo('2026-05-05 10:30:00');
    $this->office = Office::open();
    $this->second = Project::factory()->for($this->office->workspace)->create();
    $this->secondPlace = Environment::factory()->for($this->second)->create();
    $this->actingAs($this->office->user);
    $this->change = fn (Membership $membership, array $body) => $this->patchJson($this->office->url("members/{$membership->id}"), $body);
    $this->invite = fn (array $body = []) => $this->postJson($this->office->url('members'), ['name' => 'New', 'email' => 'new@example.com', 'role' => 'member', ...$body]);
});

it('tells owners everything and others only what they need', function () {
    $limited = $this->office->limited([$this->second], ['last_seen_at' => now()->subDay()]);
    $limited->user->forceFill(['two_factor_secret' => encrypt('x'), 'two_factor_confirmed_at' => now()])->save();
    $blocked = $this->office->limited([], ['blocked_at' => now()]);
    $rows = fn (): array => array_column($this->getJson($this->office->url('members'))->assertOk()->json('data'), null, 'id');

    expect($rows()[$limited->id])->toMatchArray([
        'role' => 'member', 'isPending' => false, 'isBlocked' => false, 'projectIds' => [$this->second->id], 'hasTwoFactor' => true,
        'lastSeenAt' => '2026-05-04T10:30:00Z', 'invitedAt' => null,
    ])->and($rows()[$blocked->id])->toMatchArray(['isBlocked' => true, 'projectIds' => []])
        ->and($rows()[$this->office->membershipOf($this->office->user)->id]['projectIds'])->toBeNull();
    $ownerKeys = array_keys($rows()[$limited->id]);

    $this->actingAs($this->office->member(MemberRole::Member));
    expect($rows())->not->toHaveKey($blocked->id)
        ->and(array_keys($rows()[$limited->id]))->toBe($ownerKeys)
        ->and($rows()[$limited->id])->toMatchArray(['isBlocked' => false, 'projectIds' => null, 'hasTwoFactor' => false, 'lastSeenAt' => null, 'invitedAt' => null]);
});

it('stores the projects of an invitation and keeps them when it is repeated', function () {
    ($this->invite)(['projectIds' => [$this->second->id]])->assertCreated()->assertJsonPath('data.projectIds', [$this->second->id])->assertJsonPath('data.invitedAt', '2026-05-05T10:30:00Z');
    ($this->invite)()->assertCreated()->assertJsonPath('data.projectIds', [$this->second->id]);
    ($this->invite)(['projectIds' => []])->assertCreated()->assertJsonPath('data.projectIds', []);
    ($this->invite)(['projectIds' => null])->assertCreated()->assertJsonPath('data.projectIds', null);
    ($this->invite)(['email' => 'boss@example.com', 'role' => 'owner', 'projectIds' => [$this->second->id]])->assertJsonPath('data.projectIds', null);
});

it('refuses projects of other workspaces and unknown ones', function () {
    $member = $this->office->limited([$this->second]);

    foreach ([Office::open('other')->project->id, 999_999] as $id) {
        ($this->invite)(['projectIds' => [$id]])->assertJsonValidationErrorFor('projectIds');
        ($this->change)($member, ['role' => 'viewer', 'projectIds' => [$this->second->id, $id]])->assertJsonValidationErrorFor('projectIds');
    }

    expect(Membership::query()->whereRelation('user', 'email', 'new@example.com')->exists())->toBeFalse()
        ->and($member->refresh())->role->toBe(MemberRole::Member)->visibleProjectIds()->toBe([$this->second->id]);
});

it('changes any part of a member on its own', function () {
    $member = $this->office->limited([$this->second]);

    ($this->change)($member, ['role' => 'viewer'])->assertOk()->assertJsonPath('data.role', 'viewer')->assertJsonPath('data.projectIds', [$this->second->id]);
    ($this->change)($member, ['projectIds' => [$this->office->project->id]])->assertOk()->assertJsonPath('data.role', 'viewer')->assertJsonPath('data.projectIds', [$this->office->project->id]);
    ($this->change)($member, ['projectIds' => null])->assertOk()->assertJsonPath('data.projectIds', null);
    ($this->change)($member, ['projectIds' => [$this->second->id]])->assertOk();
    ($this->change)($member, ['role' => 'owner'])->assertOk()->assertJsonPath('data.projectIds', null);
    ($this->change)($member, ['role' => 'member'])->assertOk()->assertJsonPath('data.projectIds', null);
    expect(DB::table('membership_project')->count())->toBe(0);
});

it('locks a blocked member out at once and restores the same access', function () {
    $member = $this->office->limited([$this->second], ['role' => MemberRole::Viewer]);
    ($this->change)($member, ['isBlocked' => true])->assertOk()->assertJsonPath('data.isBlocked', true);

    $this->actingAs($member->user);
    $this->getJson($this->office->url('overview'))->assertNotFound();
    $this->getJson($this->office->url('notifications/mine'))->assertNotFound();
    $this->getJson('/api/v1/session')->assertJsonPath('workspaces', []);
    config(['monitor.live.hub' => 'http://web:8082/.well-known/mercure']);
    $this->postJson('/api/v1/live')->assertExactJson(['data' => null]);

    $this->actingAs($this->office->user);
    ($this->change)($member, ['isBlocked' => false])->assertOk()->assertJsonPath('data.role', 'viewer')->assertJsonPath('data.projectIds', [$this->second->id]);
    $this->actingAs($member->user)->getJson($this->office->url('projects'))->assertOk()->assertJsonCount(1, 'data');
});

it('refuses the invitation of a blocked person', function () {
    $invitation = ($this->invite)()->json('data');
    ($this->change)(Membership::query()->findOrFail($invitation['id']), ['isBlocked' => true])->assertOk();
    ($this->invite)()->assertJsonValidationErrorFor('email');

    auth()->forgetGuards();
    $this->flushSession();
    $this->getJson('/api/v1'.parse_url($invitation['inviteUrl'], PHP_URL_PATH).'?'.parse_url($invitation['inviteUrl'], PHP_URL_QUERY))->assertStatus(410);
});

it('keeps one active owner', function () {
    $owner = $this->office->membershipOf($this->office->user);
    $this->office->limited([], ['role' => MemberRole::Owner, 'blocked_at' => now()]);
    ($this->invite)(['email' => 'boss@example.com', 'role' => 'owner'])->assertCreated();

    ($this->change)($owner, ['isBlocked' => true])->assertUnprocessable();
    ($this->change)($owner, ['role' => 'member'])->assertUnprocessable();
    $this->deleteJson($this->office->url("members/{$owner->id}"))->assertUnprocessable();
    ($this->change)($owner, ['isBlocked' => false, 'role' => 'owner'])->assertOk();

    $this->office->member(MemberRole::Owner);
    ($this->change)($owner, ['isBlocked' => true])->assertOk();
});

it('gives a problem only to an active member who sees its project', function () {
    $problem = Problem::factory()->for($this->secondPlace)->create();
    $assign = fn (Membership $membership) => $this->postJson($this->office->url("problems/{$problem->id}/assign"), ['userId' => $membership->user_id]);

    $assign($this->office->limited([$this->second]))->assertOk();
    $assign($this->office->limited([$this->office->project]))->assertJsonValidationErrorFor('userId');
    $assign($this->office->limited([$this->second], ['blocked_at' => now()]))->assertJsonValidationErrorFor('userId');
    $assign($this->office->limited([$this->second], ['invited_at' => now()]))->assertJsonValidationErrorFor('userId');
});

it('frees the problems in lost projects only', function () {
    $member = $this->office->membershipOf($this->office->member(MemberRole::Member));
    $own = ['owner_id' => $member->user_id];
    $kept = Problem::factory()->for($this->office->environment)->create($own);
    $lost = Problem::factory()->for($this->secondPlace)->create($own);
    $elsewhere = Problem::factory()->for(Office::open('other')->environment)->create($own);

    ($this->change)($member, ['projectIds' => [$this->office->project->id]])->assertOk();
    expect($kept->refresh()->owner_id)->toBe($member->user_id)->and($lost->refresh()->owner_id)->toBeNull();

    ($this->change)($member, ['isBlocked' => true])->assertOk();
    expect($kept->refresh()->owner_id)->toBeNull()->and($elsewhere->refresh()->owner_id)->toBe($member->user_id);
});

it('remembers the last visit without writing at every request', function () {
    $membership = $this->office->membershipOf($this->office->user);
    $seen = function (): ?string {
        $this->getJson($this->office->url('projects'))->assertOk();

        return $this->office->membershipOf($this->office->user)->last_seen_at?->format('H:i');
    };

    expect($membership->last_seen_at)->toBeNull()->and($seen())->toBe('10:30');
    $this->travel(4)->minutes();
    expect($seen())->toBe('10:30');
    $this->travel(2)->minutes();
    expect($seen())->toBe('10:36');
});

it('costs a member who sees everything no query more than an owner before', function () {
    $this->getJson($this->office->url('projects'));
    $queries = function (): array {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson($this->office->url('projects'))->assertOk();
        DB::disableQueryLog();

        return array_column(DB::getQueryLog(), 'query');
    };

    expect(implode("\n", $queries()))->not->toContain('membership_project');
});
