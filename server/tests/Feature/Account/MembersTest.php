<?php

declare(strict_types=1);

use App\Core\Enums\MemberRole;
use App\Models\Membership;
use App\Models\Problem;
use App\Models\User;
use App\Modules\Account\Notifications\InvitationNotification;
use Illuminate\Support\Facades\Notification;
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

function sentInvitation(User $user): InvitationNotification
{
    return Notification::sent($user, InvitationNotification::class)->last();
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

it('makes nobody with an account a member without their own signed in acceptance', function (string $mailer) {
    config(['mail.default' => $mailer]);
    Notification::fake();
    $known = User::factory()->create(['email' => 'known@example.com', 'name' => 'Known'])->refresh();
    $office = Office::open();
    $member = invite($office, 'Known@example.com');
    $membership = Membership::query()->findOrFail($member['id']);
    $path = apiPath($member['inviteUrl'] ?? sentInvitation($known)->url);
    expect($member['isPending'])->toBeTrue()->and($office->workspace->users()->whereKey($known->id)->exists())->toBeFalse();

    $this->postJson($path)->assertForbidden();
    signOut();
    $this->getJson($path)->assertOk()->assertJsonPath('data.hasAccount', true);
    $this->postJson($path, ['name' => 'Eve', ...NEW_PASSWORD])->assertUnauthorized();

    $this->flushSession();
    $this->actingAs($known);
    $this->getJson('/api/v1/session')->assertJsonPath('workspaces', []);
    $this->getJson($office->url('overview'))->assertNotFound();
    expect($membership->refresh()->invited_at)->not->toBeNull();

    $this->postJson($path)->assertNoContent();
    $this->getJson($office->url('overview'))->assertOk();
    $this->postJson($path)->assertStatus(410);
    expect($known->refresh()->name)->toBe('Known');

    $this->flushSession();
    $this->actingAs($office->user);
    $this->postJson($office->url('members'), ['name' => 'Known', 'email' => 'known@example.com', 'role' => 'viewer'])
        ->assertJsonValidationErrorFor('email');
})->with(['array', 'smtp']);

it('hands out a link only while the server cannot send mail', function () {
    Notification::fake();
    $office = Office::open();
    $office->workspace->update(['locale' => 'sk']);
    expect(invite($office))->isMailed->toBeFalse()->inviteUrl->toStartWith((string) config('app.url'));
    Notification::assertNothingSent();

    config(['mail.default' => 'smtp']);
    $answer = $this->postJson($office->url('members'), ['name' => 'New', 'email' => 'new@example.com', 'role' => 'member'])->assertCreated();
    $user = User::query()->where('email', 'new@example.com')->sole();
    $invitation = sentInvitation($user);

    expect($answer->json('data'))->toMatchArray(['inviteUrl' => null, 'isMailed' => true])
        ->and($answer->getContent())->not->toContain('signature')
        ->and($invitation->locale)->toBe('sk')
        ->and($invitation->hasAccount)->toBeFalse();
    signOut();
    $this->postJson(apiPath($invitation->url), ['name' => 'Nina', ...NEW_PASSWORD])->assertNoContent();
    expect($user->refresh()->email_verified_at)->not->toBeNull();
});

it('leaves an address unconfirmed when the link came from the inviting owner', function () {
    $path = apiPath(invite(Office::open())['inviteUrl']);
    signOut();
    $this->postJson($path, ['name' => 'Nina', ...NEW_PASSWORD])->assertNoContent();
    $this->getJson('/api/v1/session')->assertJsonPath('user.isEmailConfirmed', false);
});

it('opens only the workspace of the accepted link', function () {
    Notification::fake();
    config(['mail.default' => 'smtp']);
    [$first, $second] = [Office::open('first'), Office::open('second')];
    invite($first);
    $user = User::query()->where('email', 'new@example.com')->sole();
    $path = apiPath(sentInvitation($user)->url);
    invite($second);
    signOut();

    $this->postJson($path, ['name' => 'Nina', ...NEW_PASSWORD])->assertNoContent();
    $this->getJson('/api/v1/session')->assertJsonCount(1, 'workspaces')->assertJsonPath('workspaces.0.slug', 'first');
    $this->getJson($second->url('overview'))->assertNotFound();
});

it('lets no name place a link or formatting in a mail', function () {
    $text = (new InvitationNotification('https://monitor.example.com/x', '[Win](https://evil.example.com) **now**', 'Eve <b>evil.example.com</b>', false))
        ->toMail(new stdClass)->introLines[0];

    expect($text)->toBe('Eve b evil example com b invites you to the workspace Win https evil example com now.');
});

it('gives a problem to active members only', function () {
    $office = Office::open();
    $problem = Problem::factory()->for($office->environment)->create();
    $invited = invite($office)['user']['id'];

    $this->postJson($office->url("problems/{$problem->id}/assign"), ['userId' => $invited])->assertJsonValidationErrorFor('userId');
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
