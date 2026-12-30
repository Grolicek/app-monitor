<?php

declare(strict_types=1);

use App\Core\Enums\AccountSource;
use App\Core\Enums\MemberRole;
use App\Models\AuditEntry;
use App\Models\Membership;
use App\Models\User;
use App\Modules\Account\Notifications\EmailChangedNotification;
use App\Modules\Account\Notifications\InvitationNotification;
use App\Modules\Account\Notifications\PasswordElsewhereNotification;
use App\Modules\Account\Notifications\ResetPasswordNotification;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Api\Office;
use Tests\Support\FakeDirectory;

function personOf(Office $office, array $attributes = [], MemberRole $role = MemberRole::Member): Membership
{
    $user = $office->member($role);
    $user->forceFill($attributes)->save();

    return $office->membershipOf($user);
}

function turnOnProvider(): void
{
    config(['services.oidc' => [
        'enabled' => true, 'issuer' => 'https://id.example.com', 'client_id' => 'a', 'client_secret' => 'b', 'label' => 'Company', 'scopes' => ['openid'],
    ]]);
}

function anAdministratorOf(Office $office): User
{
    $office->user->forceFill(['is_administrator' => true])->save();

    return $office->user->refresh();
}

beforeEach(function () {
    $this->office = Office::open();
    $this->actingAs($this->office->user);
    $this->directory = FakeDirectory::install()->add('anna')->add('boris');
    $this->account = fn (Membership $membership, string $path = ''): string => $this->office->url("members/{$membership->id}/account{$path}");
});

it('shows an owner one person in detail', function () {
    $member = personOf($this->office, ['name' => 'Nina', 'oidc_issuer' => 'https://id.example.com', 'oidc_subject' => 'nina-subject']);

    $answer = $this->getJson($this->office->url("members/{$member->id}"))->assertOk()
        ->assertJsonPath('data.source', 'local')->assertJsonPath('data.isAdministrator', false)
        ->assertJsonPath('data.account.isSsoLinked', true)->assertJsonPath('data.account.workspaces', null)
        ->assertJsonPath('data.can', ['manageAccount' => true, 'changeSource' => true, 'setAdministrator' => false, 'remove' => true])
        ->assertJsonPath('data.sources', ['local', 'directory'])->assertJsonPath('data.sessions', []);
    expect($answer->getContent())->not->toContain('nina-subject');

    $own = $this->office->membershipOf($this->office->user);
    $this->getJson($this->office->url("members/{$own->id}"))
        ->assertJsonPath('data.can', ['manageAccount' => false, 'changeSource' => true, 'setAdministrator' => false, 'remove' => false]);
});

it('lets no owner touch an account that is shared, an administrator or not yet accepted', function (callable $prepare) {
    $second = Office::open('second');
    $member = personOf($this->office, ['email' => 'nina@example.com']);
    $prepare($member, $second);
    $before = $member->user->refresh()->getAttributes();

    $this->getJson($this->office->url("members/{$member->id}"))->assertJsonPath('data.can.manageAccount', false)
        ->assertJsonPath('data.can.changeSource', false)->assertJsonPath('data.sessions', []);
    $this->patchJson(($this->account)($member), ['email' => 'eve@example.com'])->assertForbidden();
    $this->patchJson(($this->account)($member), ['name' => 'Eve'])->assertForbidden();
    $this->patchJson(($this->account)($member), ['source' => 'directory', 'username' => 'anna'])->assertForbidden();
    $this->patchJson(($this->account)($member), ['isAdministrator' => ! $member->user->is_administrator])->assertForbidden();
    $this->postJson(($this->account)($member, '/password-link'))->assertForbidden();
    $this->deleteJson(($this->account)($member, '/two-factor'))->assertForbidden();
    $this->deleteJson(($this->account)($member, '/sessions'))->assertForbidden();
    $this->deleteJson(($this->account)($member, '/sessions/'.str_repeat('a', 32)))->assertForbidden();
    expect($member->user->refresh()->getAttributes())->toBe($before);
})->with([
    'shared' => [fn (Membership $member, Office $second) => $second->workspace->memberships()->create(['user_id' => $member->user_id, 'role' => MemberRole::Viewer])],
    'blocked elsewhere' => [fn (Membership $member, Office $second) => $second->workspace->memberships()->create(['user_id' => $member->user_id, 'role' => MemberRole::Viewer, 'blocked_at' => now()])],
    'administrator' => [fn (Membership $member) => $member->user->forceFill(['is_administrator' => true])->save()],
    'invited with an account' => [fn (Membership $member) => $member->update(['invited_at' => now()])],
]);

it('opens the account of people to owners of their workspace only', function () {
    $member = personOf($this->office);
    $this->actingAs($this->office->member(MemberRole::Member));
    $this->getJson($this->office->url("members/{$member->id}"))->assertForbidden();
    $this->getJson($this->office->url('directory/people?search=anna'))->assertForbidden();

    $second = Office::open('second');
    $this->actingAs($second->user);
    $this->getJson($second->url("members/{$member->id}"))->assertNotFound();
    $this->patchJson($second->url("members/{$member->id}/account"), ['name' => 'Eve'])->assertNotFound();
    $this->postJson($second->url("members/{$member->id}/account/password-link"))->assertNotFound();
});

it('lets an administrator manage a shared account and read its workspaces', function () {
    $second = Office::open('second');
    $member = personOf($this->office);
    $second->workspace->memberships()->create(['user_id' => $member->user_id, 'role' => MemberRole::Viewer]);
    $this->actingAs(anAdministratorOf($this->office));

    $this->patchJson(($this->account)($member), ['name' => 'Nina B', 'isAdministrator' => true])->assertOk()
        ->assertJsonPath('data.user.name', 'Nina B')->assertJsonPath('data.isAdministrator', true)
        ->assertJsonCount(2, 'data.account.workspaces')->assertJsonPath('data.can.setAdministrator', true);
    $this->patchJson(($this->account)($member), ['isAdministrator' => false])->assertOk();
    $own = $this->office->membershipOf($this->office->user);
    $this->patchJson(($this->account)($own), ['isAdministrator' => false])->assertUnprocessable()->assertJsonValidationErrorFor('isAdministrator');
});

it('changes name and address and leaves the new address unconfirmed', function () {
    config(['mail.default' => 'smtp']);
    Notification::fake();
    User::factory()->create(['email' => 'taken@example.com']);
    $member = personOf($this->office, ['name' => 'Nina', 'email' => 'nina@example.com']);

    $this->patchJson(($this->account)($member), ['email' => 'Taken@example.com'])->assertJsonValidationErrorFor('email');
    $this->patchJson(($this->account)($member), ['name' => 'Nina B', 'email' => 'New@Example.com'])->assertOk()
        ->assertJsonPath('data.user.email', 'new@example.com')->assertJsonPath('data.account.isEmailConfirmed', false);
    Notification::assertSentOnDemand(EmailChangedNotification::class, fn ($notification, $channels, $notifiable): bool => $notifiable->routes['mail'] === 'nina@example.com');
    expect(AuditEntry::query()->where('action', 'account.changed')->sole()->changes)->toEqual([
        ['field' => 'name', 'before' => 'Nina', 'after' => 'Nina B'],
        ['field' => 'email', 'before' => 'nina@example.com', 'after' => 'new@example.com'],
    ]);
});

it('refuses to change the own address and password without the profile', function () {
    $own = $this->office->membershipOf(anAdministratorOf($this->office));

    $this->patchJson(($this->account)($own), ['email' => 'eve@example.com'])->assertForbidden();
    $this->postJson(($this->account)($own, '/password-link'))->assertForbidden();
    $this->deleteJson(($this->account)($own, '/two-factor'))->assertForbidden();
});

it('moves a person to the directory and back', function () {
    $member = personOf($this->office, ['email' => 'old@example.com', 'remember_token' => 'old', 'pending_email' => 'x@example.com']);
    $password = $member->user->password;

    $this->patchJson(($this->account)($member), ['source' => 'directory'])->assertJsonValidationErrorFor('username');
    $this->patchJson(($this->account)($member), ['source' => 'directory', 'username' => 'nobody'])->assertJsonValidationErrorFor('username');
    $this->patchJson(($this->account)($member), ['source' => 'sso'])->assertJsonValidationErrorFor('source');
    $this->patchJson(($this->account)($member), ['source' => 'directory', 'username' => 'Anna', 'name' => 'Ignored'])->assertOk()
        ->assertJsonPath('data.source', 'directory')->assertJsonPath('data.account.username', 'anna')
        ->assertJsonPath('data.user.email', 'anna@example.com')->assertJsonPath('data.user.name', 'Anna Directory')->assertJsonPath('data.resetUrl', null);
    expect($member->user->refresh())->password->not->toBe($password)->remember_token->not->toBe('old')->pending_email->toBeNull();

    $this->patchJson(($this->account)($member), ['name' => 'Eve'])->assertJsonValidationErrorFor('name');
    $this->postJson(($this->account)($member, '/password-link'))->assertUnprocessable();
    $second = personOf($this->office);
    $this->patchJson(($this->account)($second), ['source' => 'directory', 'username' => 'anna'])->assertJsonValidationErrorFor('username');

    $url = $this->patchJson(($this->account)($member), ['source' => 'local'])->assertOk()->assertJsonPath('data.source', 'local')
        ->assertJsonPath('data.account.username', null)->json('data.resetUrl');
    expect($url)->toStartWith((string) config('app.url'))->and($member->user->refresh()->directory_id)->toBeNull();
});

it('confirms no address through a link that an owner handed over', function () {
    $member = personOf($this->office, ['email' => 'nina@example.com', 'email_verified_at' => null]);
    $url = $this->postJson(($this->account)($member, '/password-link'))->assertOk()->assertJsonPath('data.isMailed', false)->json('data.url');
    auth()->forgetGuards();
    $this->flushSession();

    $this->postJson('/reset-password', [
        'token' => basename((string) parse_url($url, PHP_URL_PATH)), 'email' => 'nina@example.com',
        'password' => 'a-new-password', 'password_confirmation' => 'a-new-password',
    ])->assertOk();
    expect($member->user->refresh())->email_verified_at->toBeNull()->and(Hash::check('a-new-password', $member->user->password))->toBeTrue();
});

it('mails a password link and never shows it', function () {
    config(['mail.default' => 'smtp']);
    Notification::fake();
    $member = personOf($this->office);

    $this->postJson(($this->account)($member, '/password-link'))->assertOk()->assertExactJson(['data' => ['isMailed' => true, 'url' => null]]);
    Notification::assertSentTo($member->user, ResetPasswordNotification::class);
});

it('sends no reset link to people without a password of this server', function (array $attributes, array $config) {
    config($config);
    Notification::fake();
    $member = personOf($this->office, ['email' => 'nina@example.com', ...$attributes]);
    auth()->forgetGuards();
    $this->flushSession();

    $this->postJson('/forgot-password', ['email' => 'nina@example.com'])->assertOk();
    Notification::assertNotSentTo($member->user, ResetPasswordNotification::class);
    Notification::assertSentTo($member->user, PasswordElsewhereNotification::class);
    $token = Password::broker()->createToken($member->user);
    $this->postJson('/reset-password', ['token' => $token, 'email' => 'nina@example.com', 'password' => 'a-new-password', 'password_confirmation' => 'a-new-password'])
        ->assertJsonValidationErrorFor('email');
})->with([
    'directory' => [['source' => 'directory'], []],
    'sso' => [['source' => 'sso'], []],
    'passwords off' => [[], ['monitor.security.allows_password_sign_in' => false]],
]);

it('removes the second factor of a person', function () {
    $member = personOf($this->office, ['two_factor_secret' => encrypt('x'), 'two_factor_confirmed_at' => now()]);

    $this->deleteJson(($this->account)($member, '/two-factor'))->assertNoContent();
    expect($member->user->refresh()->hasEnabledTwoFactorAuthentication())->toBeFalse()
        ->and(AuditEntry::query()->where('action', 'account.two_factor_removed')->count())->toBe(1);
});

it('adds people of the directory at once', function () {
    $answer = $this->postJson($this->office->url('members'), ['source' => 'directory', 'username' => 'anna', 'role' => 'member'])->assertCreated()
        ->assertJsonPath('data.isPending', false)->assertJsonPath('data.source', 'directory')->assertJsonPath('data.inviteUrl', null)->assertJsonPath('data.isMailed', false);
    expect($answer->json('data.user.email'))->toBe('anna@example.com');

    $this->postJson($this->office->url('members'), ['source' => 'directory', 'username' => 'anna', 'role' => 'member'])->assertJsonValidationErrorFor('username');
    $this->postJson($this->office->url('members'), ['source' => 'directory', 'role' => 'member'])->assertJsonValidationErrorFor('username');
    $this->getJson($this->office->url('directory/people?search=direc'))->assertOk()->assertJsonPath('data', [
        ['username' => 'anna', 'name' => 'Anna Directory', 'email' => 'anna@example.com', 'isMember' => true],
        ['username' => 'boris', 'name' => 'Boris Directory', 'email' => 'boris@example.com', 'isMember' => false],
    ]);

    $second = Office::open('second');
    $this->actingAs($second->user)->postJson($second->url('members'), ['source' => 'directory', 'username' => 'anna', 'role' => 'viewer'])->assertCreated();
    expect(User::query()->where('directory_id', 'id-anna')->count())->toBe(1);
});

it('adds nobody from the directory whose address has an account', function () {
    User::factory()->create(['email' => 'anna@example.com']);

    $this->postJson($this->office->url('members'), ['source' => 'directory', 'username' => 'anna', 'role' => 'member'])->assertJsonValidationErrorFor('username');
    expect($this->office->workspace->memberships()->count())->toBe(1);
});

it('says when the directory does not answer', function () {
    $this->directory->isDown = true;
    $this->getJson($this->office->url('directory/people?search=anna'))->assertJsonValidationErrorFor('search');
    $this->postJson($this->office->url('members'), ['source' => 'directory', 'username' => 'anna', 'role' => 'member'])->assertJsonValidationErrorFor('username');

});

it('says when the directory is turned off', function () {
    config(['monitor.directory.is_enabled' => false]);
    $this->getJson($this->office->url('directory/people?search=anna'))->assertJsonValidationErrorFor('search');
    $this->postJson($this->office->url('members'), ['source' => 'directory', 'username' => 'anna', 'role' => 'member'])->assertJsonValidationErrorFor('source');
});

it('invites a person who signs in through the provider without a password', function () {
    turnOnProvider();
    config(['mail.default' => 'smtp']);
    Notification::fake();
    $id = $this->postJson($this->office->url('members'), ['source' => 'sso', 'name' => 'Nina', 'email' => 'nina@example.com', 'role' => 'member'])
        ->assertCreated()->assertJsonPath('data.isPending', true)->json('data.user.id');
    $user = User::query()->findOrFail($id);
    $invitation = Notification::sent($user, InvitationNotification::class)->sole();
    expect($user->source)->toBe(AccountSource::Sso)->and($invitation->toMail($user)->introLines[1])->toBe('Sign in with Company to accept.');

    auth()->forgetGuards();
    $this->flushSession();
    $path = '/api/v1'.parse_url($invitation->url, PHP_URL_PATH).'?'.parse_url($invitation->url, PHP_URL_QUERY);
    $this->getJson($path)->assertJsonPath('data.source', 'sso');
    $this->postJson($path, ['name' => 'Eve', 'password' => 'a-long-password', 'password_confirmation' => 'a-long-password'])->assertForbidden();
    $this->assertGuest();
});
