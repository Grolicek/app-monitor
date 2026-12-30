<?php

declare(strict_types=1);

use App\Core\Enums\MemberRole;
use App\Models\Membership;
use App\Models\Problem;
use App\Models\User;
use Tests\Feature\Api\Office;

const NEW_PASSWORD = ['password' => 'a-long-password', 'password_confirmation' => 'a-long-password'];

function invite(Office $office, string $email = 'new@example.com', string $role = 'member'): array
{
    return test()->actingAs($office->user)
        ->postJson($office->url('members'), ['name' => 'New', 'email' => $email, 'role' => $role])
        ->assertCreated()
        ->json('data');
}

function apiPath(string $inviteUrl): string
{
    return '/api/v1'.parse_url($inviteUrl, PHP_URL_PATH).'?'.parse_url($inviteUrl, PHP_URL_QUERY);
}

function signOut(): void
{
    auth()->forgetGuards();
    test()->flushSession();
}

it('lets an invited person set a password once', function () {
    $office = Office::open();
    $member = invite($office);
    expect($member)->toMatchArray(['role' => 'member', 'isPending' => true]);
    signOut();

    $path = apiPath($member['inviteUrl']);
    $this->getJson($path)->assertOk()->assertJsonPath('data.email', 'new@example.com')->assertJsonPath('data.workspaceName', $office->workspace->name);
    $this->postJson($path, ['name' => 'Nina', ...NEW_PASSWORD])->assertNoContent();
    $this->getJson('/api/v1/session')->assertJsonPath('user.name', 'Nina')->assertJsonPath('workspaces.0.slug', 'office');
    $this->postJson($path, ['name' => 'Eve', ...NEW_PASSWORD])->assertStatus(410);
});

it('refuses a changed or expired invitation', function () {
    $path = apiPath(invite(Office::open())['inviteUrl']);
    signOut();

    $this->getJson(preg_replace('/expires=\d+/', 'expires=9999999999', $path))->assertForbidden();
    $this->travel(8)->days();
    $this->getJson($path)->assertForbidden();
});

it('never hands the link of a pending person to a second workspace', function () {
    invite(Office::open('first'));

    expect(invite(Office::open('second'))['inviteUrl'])->toBeNull();
});

it('adds a known person without a link and refuses a second membership', function () {
    User::factory()->create(['email' => 'known@example.com', 'name' => 'Known']);
    $office = Office::open();
    $member = invite($office, 'Known@example.com');

    expect($member['inviteUrl'])->toBeNull()->and($member['user']['name'])->toBe('Known')->and($member['isPending'])->toBeFalse();
    $this->postJson($office->url('members'), ['name' => 'Known', 'email' => 'known@example.com', 'role' => 'viewer'])
        ->assertJsonValidationErrorFor('email');
});

it('protects the last owner', function () {
    $office = Office::open();
    $owner = Membership::query()->where('user_id', $office->user->id)->sole();
    $this->actingAs($office->user);

    $this->deleteJson($office->url("members/{$owner->id}"))->assertUnprocessable();
    $this->patchJson($office->url("members/{$owner->id}"), ['role' => 'viewer'])->assertUnprocessable();

    invite($office, 'pending@example.com', 'owner');
    $this->deleteJson($office->url("members/{$owner->id}"))->assertUnprocessable();

    $office->member(MemberRole::Owner);
    $this->patchJson($office->url("members/{$owner->id}"), ['role' => 'viewer'])->assertOk()->assertJsonPath('data.role', 'viewer');
});

it('frees the problems of a removed member and deletes a pending account', function () {
    $office = Office::open();
    $colleague = $office->member(MemberRole::Member);
    $problem = Problem::factory()->for($office->environment)->create(['owner_id' => $colleague->id]);
    $membership = Membership::query()->where('user_id', $colleague->id)->sole();
    $pending = invite($office);

    $this->deleteJson($office->url("members/{$membership->id}"))->assertNoContent();
    $this->deleteJson($office->url("members/{$pending['id']}"))->assertNoContent();

    expect($problem->refresh()->owner_id)->toBeNull()
        ->and(User::query()->whereKey($colleague->id)->exists())->toBeTrue()
        ->and(User::query()->where('email', 'new@example.com')->exists())->toBeFalse();
});
