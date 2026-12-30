<?php

declare(strict_types=1);

use App\Core\Enums\AccountSource;
use App\Models\AuditEntry;
use App\Models\User;
use App\Modules\Account\Directory\DirectoryAccounts;
use App\Modules\Account\Directory\DirectoryPerson;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use PragmaRX\Google2FA\Google2FA;
use Tests\Feature\Api\Office;
use Tests\Support\FakeDirectory;

const DIRECTORY_PASSWORD = 'directory-password';

function enter(string $login, string $password = DIRECTORY_PASSWORD)
{
    return test()->postJson('/login', ['email' => $login, 'password' => $password, 'remember' => false]);
}

function directoryUser(string $username, array $attributes = []): User
{
    $user = User::factory()->create(['email' => "{$username}@example.com", 'name' => $username]);
    $user->forceFill(['source' => AccountSource::Directory, 'directory_id' => "id-{$username}", 'username' => $username, ...$attributes])->save();

    return $user->refresh();
}

beforeEach(function () {
    config(['auth.timebox_duration' => 1000]);
    $this->office = Office::open();
    $this->directory = FakeDirectory::install(['creates_accounts' => true, 'workspace_id' => $this->office->workspace->id, 'default_role' => 'viewer']);
});

it('signs a person in by user name and by address', function (string $login) {
    $user = directoryUser('anna');
    $this->directory->add('anna');

    enter($login)->assertOk()->assertExactJson(['two_factor' => false]);
    $this->assertAuthenticatedAs($user);
    expect($user->refresh())->name->toBe('Anna Directory')->directory_synced_at->not->toBeNull();
})->with(['anna', 'ANNA', 'anna@example.com', ' Anna@Example.com ']);

it('checks the password only once although the sign in has two steps', function () {
    $this->directory->add('anna');
    enter('anna')->assertOk();

    expect(array_count_values($this->directory->binds)['uid=anna,ou=people,dc=example,dc=com'])->toBe(1);
});

it('accepts no password that a server would wave through', function (string $password) {
    $this->directory->add('anna');

    enter('anna', $password)->assertUnprocessable();
    $this->assertGuest();
    expect($this->directory->binds)->not->toContain('uid=anna,ou=people,dc=example,dc=com');
})->with(['empty' => '', 'zero byte' => "\0", 'after a zero byte' => "\0directory-password"]);

it('keeps the login inside its place in the filter', function (string $login) {
    $this->directory->add('anna')->add('boris');

    enter($login)->assertUnprocessable();
    $this->assertGuest();
})->with(['*', 'an*', 'anna)(uid=*', '*)(|(uid=*', 'anna\\2a', 'x)(objectClass=*)(&(uid=a', "an\0na", str_repeat('a', 5000)]);

it('refuses a wrong password and a disabled person', function () {
    $this->directory->add('anna')->add('boris', ['useraccountcontrol' => ['514']])->add('cyril', ['accountexpires' => ['132223104000000000']]);

    enter('anna', 'wrong')->assertJsonPath('errors.email.0', 'The email address or the password is not correct');
    enter('boris')->assertUnprocessable();
    enter('cyril')->assertUnprocessable();
    $this->assertGuest();
    expect(User::query()->count())->toBe(1);
});

it('creates an account with the role of the first matching group', function () {
    config(['monitor.directory.group_roles' => [
        ['group' => 'cn=nobody,dc=example,dc=com', 'role' => 'viewer'],
        ['group' => 'CN=Operators, DC=example, DC=com', 'role' => 'member'],
        ['group' => 'cn=owners,dc=example,dc=com', 'role' => 'owner'],
    ]]);
    $this->directory->add('anna', ['memberof' => ['cn=owners,dc=example,dc=com', 'cn=operators,dc=example,dc=com']])
        ->add('boris')->addGroup('cn=owners,dc=example,dc=com', ['boris'])->add('cyril');

    foreach (['anna' => 'member', 'boris' => 'owner', 'cyril' => 'viewer'] as $username => $role) {
        enter($username)->assertOk();
        $this->getJson('/api/v1/session')->assertJsonPath('user.source', 'directory')->assertJsonPath('user.isAdministrator', false)
            ->assertJsonPath('user.email', "{$username}@example.com")->assertJsonPath('workspaces.0.role', $role);
        $this->postJson('/logout');
    }

    enter('anna')->assertOk();
    expect(User::query()->where('directory_id', 'id-anna')->count())->toBe(1)
        ->and(AuditEntry::query()->where('action', 'account.created')->count())->toBe(3);
});

it('creates nobody without permission, group, workspace or address', function (array $settings, array $person) {
    config(['monitor.directory' => [...config('monitor.directory'), ...$settings]]);
    $this->directory->add('anna', $person);

    enter('anna')->assertUnprocessable();
    $this->assertGuest();
    expect(User::query()->count())->toBe(1);
})->with([
    'turned off' => [['creates_accounts' => false], []],
    'no group' => [['default_role' => null, 'group_roles' => [['group' => 'cn=x,dc=example,dc=com', 'role' => 'owner']]], []],
    'no workspace' => [['workspace_id' => 999999], []],
    'no address' => [[], ['mail' => []]],
]);

it('never takes over an account by an equal address', function (array $attributes) {
    $existing = User::factory()->create(['email' => 'boss@example.com', 'password' => 'the-local-password']);
    $existing->forceFill($attributes)->save();
    $this->directory->add('eve', ['mail' => ['boss@example.com']]);

    enter('eve')->assertUnprocessable()->assertJsonValidationErrorFor('email');
    enter('boss@example.com')->assertUnprocessable();
    $this->assertGuest();
    expect($existing->refresh())->source->toBe($attributes['source'] ?? AccountSource::Local)->directory_id->toBeNull();
})->with([
    'local' => [[]],
    'administrator' => [['is_administrator' => true]],
    'invited' => [['invited_at' => '2026-01-01']],
    'sso' => [['source' => AccountSource::Sso]],
]);

it('keeps the address of an account when the directory wants one that is taken', function () {
    User::factory()->create(['email' => 'boss@example.com']);
    $user = directoryUser('anna');
    $this->directory->add('anna', ['mail' => ['boss@example.com']]);

    enter('anna')->assertOk();
    expect($user->refresh()->email)->toBe('anna@example.com');
});

it('follows the id when a user name moves to a new person', function () {
    $old = directoryUser('anna');
    $this->directory->add('anna', ['entryuuid' => ['id-second'], 'mail' => ['second@example.com']]);

    enter('anna')->assertOk();
    $this->assertAuthenticated();
    expect(auth()->id())->not->toBe($old->id);
});

it('accepts no local password for an account of the directory or of the provider', function (AccountSource $source) {
    $user = User::factory()->create(['email' => 'anna@example.com', 'password' => 'the-local-password']);
    $user->forceFill(['source' => $source, 'directory_id' => 'id-anna'])->save();
    $this->directory->add('anna');

    enter('anna@example.com', 'the-local-password')->assertUnprocessable();
    $this->assertGuest();
})->with([AccountSource::Directory, AccountSource::Sso]);

it('keeps local people working while the directory is down', function () {
    Log::spy();
    User::factory()->create(['email' => 'local@example.com', 'password' => 'the-local-password']);
    $this->directory->isDown = true;

    $down = enter('anna')->assertUnprocessable()->json('message');
    expect($down)->toContain('directory does not answer')
        ->and(enter('boris')->json('message'))->toBe($down)
        ->and(enter('local@example.com', 'wrong')->json('message'))->toBe($down)
        ->and($this->directory->opened)->toBe(1);
    Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context): bool => ! str_contains((string) json_encode($context), DIRECTORY_PASSWORD));

    enter('local@example.com', 'the-local-password')->assertOk();
});

it('never sends a password over an unencrypted connection to a different host', function () {
    config(['monitor.directory.encryption' => 'none']);
    $this->directory->add('anna');

    enter('anna')->assertUnprocessable();
    expect($this->directory->binds)->toBe([]);

    config(['monitor.directory.hosts' => ['127.0.0.1']]);
    enter('anna')->assertOk();
});

it('turns local passwords off for everybody but administrators', function () {
    config(['monitor.security.allows_password_sign_in' => false]);
    User::factory()->create(['email' => 'local@example.com', 'password' => 'the-local-password']);
    User::factory()->create(['email' => 'boss@example.com', 'password' => 'the-local-password'])->forceFill(['is_administrator' => true])->save();

    enter('local@example.com', 'wrong')->assertJsonPath('errors.email.0', 'The email address or the password is not correct');
    enter('local@example.com', 'the-local-password')->assertUnprocessable();
    $this->assertGuest();
    $this->getJson('/api/v1/session')->assertJsonPath('signIn', ['password' => false, 'directory' => ['enabled' => true, 'label' => 'Company', 'passwordUrl' => null], 'usesUsername' => true]);
    enter('boss@example.com', 'the-local-password')->assertOk();
});

it('asks a person of the directory for the second factor and for the password of the directory', function () {
    $secret = app(Google2FA::class)->generateSecretKey();
    $user = directoryUser('anna', ['two_factor_secret' => encrypt($secret), 'two_factor_confirmed_at' => now()]);
    $this->directory->add('anna');

    enter('anna')->assertExactJson(['two_factor' => true]);
    $this->assertGuest();
    $this->postJson('/two-factor-challenge', ['code' => app(Google2FA::class)->getCurrentOtp($secret)])->assertNoContent();
    $this->assertAuthenticatedAs($user);

    $this->postJson('/user/confirm-password', ['password' => 'password'])->assertUnprocessable();
    $this->postJson('/user/confirm-password', ['password' => ''])->assertUnprocessable();
    $this->postJson('/user/confirm-password', ['password' => DIRECTORY_PASSWORD])->assertCreated();
});

it('starts again when the account changed between the two factors', function (array $change) {
    $secret = app(Google2FA::class)->generateSecretKey();
    $user = directoryUser('anna', ['two_factor_secret' => encrypt($secret), 'two_factor_confirmed_at' => now()]);
    $this->directory->add('anna');
    enter('anna')->assertExactJson(['two_factor' => true]);
    $user->forceFill($change)->save();

    $this->postJson('/two-factor-challenge', ['code' => app(Google2FA::class)->getCurrentOtp($secret)])->assertUnprocessable();
    $this->assertGuest();
})->with(['blocked' => [['directory_disabled_at' => '2026-01-01']], 'new password' => [['password' => 'another-password']], 'new source' => [['source' => 'local']]]);

it('lets a person of the directory change neither name, address nor password', function () {
    $user = directoryUser('anna');
    $this->actingAs($user);
    $same = ['name' => $user->name, 'email' => $user->email, 'locale' => 'sk'];

    $this->putJson('/user/profile-information', $same)->assertOk();
    $this->putJson('/user/profile-information', [...$same, 'name' => 'Eve'])->assertJsonValidationErrorFor('name');
    $this->putJson('/user/profile-information', [...$same, 'email' => 'eve@example.com', 'current_password' => 'password'])->assertJsonValidationErrorFor('email');
    $this->putJson('/user/password', ['current_password' => 'password', 'password' => 'a-new-password', 'password_confirmation' => 'a-new-password'])
        ->assertJsonValidationErrorFor('current_password');
    expect($user->refresh())->locale->toBe('sk')->and(Hash::check('password', $user->password))->toBeTrue();
});

it('gives a second request for the same new person the account of the first one', function () {
    $person = new DirectoryPerson('id-anna', 'uid=anna', 'anna', 'Anna', 'anna@example.com', [], false);
    $accounts = app(DirectoryAccounts::class);

    expect($accounts->enter($person)->id)->toBe($accounts->enter($person)->id)
        ->and($this->office->workspace->memberships()->count())->toBe(2);
});
