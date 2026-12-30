<?php

declare(strict_types=1);

use App\Core\Enums\AccountSource;
use App\Models\AuditEntry;
use App\Models\User;
use App\Modules\Account\Directory\DirectoryTest;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Api\Office;
use Tests\Support\FakeDirectory;

function knownPerson(string $username): User
{
    $user = User::factory()->create(['email' => "{$username}@example.com", 'name' => $username]);
    $user->forceFill(['source' => AccountSource::Directory, 'directory_id' => "id-{$username}", 'username' => $username, 'remember_token' => 'old'])->save();
    DB::table('sessions')->insert(['id' => "session-{$username}", 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);

    return $user->refresh();
}

beforeEach(function () {
    config(['session.driver' => 'database']);
    $this->directory = FakeDirectory::install()->add('anna')->add('boris')->add('cyril');
    [$this->anna, $this->boris, $this->cyril] = array_map(knownPerson(...), ['anna', 'boris', 'cyril']);
});

it('updates people and blocks those who are gone or disabled', function () {
    $local = User::factory()->create(['name' => 'Local']);
    $this->directory->change('anna', ['cn' => ['Anna New'], 'mail' => ['new@example.com']]);
    $this->directory->change('boris', ['useraccountcontrol' => ['514']]);
    $this->directory->remove('cyril');

    $this->artisan('monitor:directory-sync')->assertSuccessful()->expectsOutputToContain('Updated: 2, blocked: 2.');

    expect($this->anna->refresh())->name->toBe('Anna New')->email->toBe('new@example.com')->directory_disabled_at->toBeNull()
        ->and($this->boris->refresh())->directory_disabled_at->not->toBeNull()->remember_token->not->toBe('old')
        ->and($this->cyril->refresh()->directory_disabled_at)->not->toBeNull()
        ->and(DB::table('sessions')->pluck('id')->all())->toBe(['session-anna'])
        ->and($local->refresh()->name)->toBe('Local')
        ->and(AuditEntry::query()->where('action', 'account.disabled_by_directory')->count())->toBe(2);

    $this->artisan('monitor:directory-sync')->expectsOutputToContain('Updated: 2, blocked: 0.');
    $this->directory->change('boris', ['useraccountcontrol' => ['512']]);
    $this->artisan('monitor:directory-sync');
    expect($this->boris->refresh()->directory_disabled_at)->toBeNull();
});

it('signs a blocked person out of an open session', function () {
    config(['session.driver' => 'array']);
    $office = Office::open();
    $this->actingAs($office->user);
    $this->getJson($office->url('overview'))->assertOk();
    $office->user->forceFill(['directory_disabled_at' => now()])->save();

    $this->getJson($office->url('overview'))->assertUnauthorized();
    $this->getJson('/api/v1/session')->assertJsonPath('user', null);
});

it('blocks nobody when the directory fails or shows nobody', function (callable $break) {
    $break($this->directory);

    $this->artisan('monitor:directory-sync')->assertFailed();
    expect(User::query()->whereNotNull('directory_disabled_at')->count())->toBe(0)->and(DB::table('sessions')->count())->toBe(3);
})->with([
    'down' => [fn (FakeDirectory $directory) => $directory->isDown = true],
    'wrong place' => [fn () => config(['monitor.directory.base_dn' => 'dc=elsewhere'])],
    'wrong service password' => [fn () => config(['monitor.directory.bind_password' => 'wrong'])],
]);

it('reads a large company in few questions', function () {
    foreach (range(1, 120) as $number) {
        User::factory()->create()->forceFill(['source' => AccountSource::Directory, 'directory_id' => "id-many{$number}"])->save();
    }

    $this->artisan('monitor:directory-sync')->assertSuccessful();
    expect(count($this->directory->filters))->toBe(3);
});

it('finds a person by a binary id', function () {
    config(['monitor.directory.id_attribute' => 'objectGUID']);
    $id = "\x28\x29\x2a\x5c\x00\xff\x10\x11\x12\x13\x14\x15\x16\x17\x18\x19";
    $this->directory->change('anna', ['objectguid' => [$id]]);
    $this->anna->forceFill(['directory_id' => bin2hex($id)])->save();

    $this->artisan('monitor:directory-sync')->assertSuccessful();
    expect($this->anna->refresh())->name->toBe('Anna Directory')->directory_disabled_at->toBeNull();
});

it('runs every hour only while it is wanted', function () {
    $event = collect(app(Schedule::class)->events())->first(fn ($event): bool => str_contains((string) $event->command, 'monitor:directory-sync'));
    expect($event->filtersPass(app()))->toBeTrue();

    config(['monitor.directory.syncs_hourly' => false]);
    expect($event->filtersPass(app()))->toBeFalse();
});

it('explains the result of a test without a secret', function (array $changes, ?string $username, bool $isOk, string $text) {
    $outcome = app(DirectoryTest::class)->run([...FakeDirectory::settings(), ...$changes], $username);

    expect($outcome->isOk)->toBe($isOk)->and($outcome->message)->toContain($text)
        ->and((string) json_encode($outcome->toArray()))->not->toContain('service-password');
})->with([
    'works' => [[], null, true, 'shows its people'],
    'person' => [['default_role' => 'viewer'], 'anna', true, 'was found'],
    'unknown person' => [[], 'nobody', false, 'nobody with this user name'],
    'no group' => [['creates_accounts' => true], 'anna', false, 'no group'],
    'wrong password' => [['bind_password' => 'wrong'], null, false, 'refused the user name'],
    'half a sign in' => [['bind_password' => ''], null, false, 'both the user name and the password'],
    'unencrypted' => [['encryption' => 'none'], null, false, 'unencrypted'],
    'address in the host' => [['hosts' => ['ldap://x evil']], null, false, 'host names'],
    'wrong place' => [['base_dn' => 'dc=elsewhere'], null, false, 'shows nobody'],
]);
