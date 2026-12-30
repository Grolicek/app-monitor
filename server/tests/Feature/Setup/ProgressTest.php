<?php

declare(strict_types=1);

use App\Models\SetupState;
use App\Models\UpdateStatus;
use App\Models\User;
use App\Modules\Setup\Reach\AddressProof;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Api\Office;
use Tests\Support\FakeDirectory;

const GENERAL = ['name' => 'Watch', 'url' => 'https://monitor.example.com', 'locale' => 'sk', 'timezone' => 'Europe/Bratislava'];

/** @return array<string, string> */
function stepStates(): array
{
    return array_column(test()->getJson('/api/v1/system/setup')->assertOk()->json('data.steps'), 'state', 'key');
}

beforeEach(function () {
    $this->office = Office::open();
    $this->office->user->forceFill(['is_administrator' => true])->save();
    $this->actingAs($this->office->user->refresh());
    Http::preventStrayRequests();
});

it('tells which steps are done, skipped and open', function () {
    expect(stepStates())->toBe(['administrator' => 'done', 'general' => 'open', 'sign-in' => 'open', 'mail' => 'open', 'updates' => 'open', 'application' => 'open']);

    $this->putJson('/api/v1/system/settings/general', GENERAL)->assertOk();
    $this->putJson('/api/v1/system/settings/mail', ['driver' => 'none'])->assertOk();
    $this->putJson('/api/v1/system/settings/directory', ['isEnabled' => false])->assertOk();
    $this->putJson('/api/v1/system/settings/updates', ['isAutomatic' => false, 'startsAt' => '03:00', 'windowHours' => 2, 'days' => [], 'keepsBackups' => 5])->assertOk();
    $this->office->environment->update(['last_event_at' => now()]);
    expect(stepStates())->toMatchArray(['general' => 'done', 'sign-in' => 'done', 'mail' => 'done', 'updates' => 'open', 'application' => 'done']);

    UpdateStatus::query()->sole()->update(['seen_at' => now()]);
    expect(stepStates()['updates'])->toBe('done');
});

it('counts no application of the demo', function () {
    $this->office->workspace->update(['settings' => ['isDemo' => true]]);
    $this->office->environment->update(['last_event_at' => now()]);

    expect(stepStates()['application'])->toBe('open');
});

it('skips a step and opens it again', function () {
    $this->patchJson('/api/v1/system/setup/mail', ['state' => 'skipped'])->assertOk();
    $this->patchJson('/api/v1/system/setup/mail', ['state' => 'skipped'])->assertOk();
    expect(stepStates()['mail'])->toBe('skipped')->and(SetupState::query()->sole()->skipped_steps)->toBe(['mail']);
    $this->patchJson('/api/v1/system/setup/mail', ['state' => 'open'])->assertOk();
    expect(stepStates()['mail'])->toBe('open');

    $this->patchJson('/api/v1/system/setup/general', ['state' => 'skipped'])->assertJsonValidationErrorFor('state');
    $this->patchJson('/api/v1/system/setup/administrator', ['state' => 'skipped'])->assertJsonValidationErrorFor('state');
    $this->patchJson('/api/v1/system/setup/mail', ['state' => 'done'])->assertJsonValidationErrorFor('state');
    $this->patchJson('/api/v1/system/setup/nothing', ['state' => 'skipped'])->assertNotFound();
});

it('ends after the required steps and stays ended', function () {
    $this->getJson('/api/v1/session')->assertJsonPath('isSetupOpen', true);
    $this->postJson('/api/v1/system/setup/finish')->assertJsonValidationErrorFor('setup');
    $this->putJson('/api/v1/system/settings/general', GENERAL)->assertOk();
    $finishedAt = $this->postJson('/api/v1/system/setup/finish')->assertOk()->json('data.finishedAt');

    $this->travel(5)->minutes();
    expect($finishedAt)->not->toBeNull()->and($this->postJson('/api/v1/system/setup/finish')->json('data.finishedAt'))->toBe($finishedAt);
    $this->getJson('/api/v1/session')->assertJsonPath('isSetupOpen', false);
});

it('belongs to administrators', function (string $method, string $path) {
    $this->actingAs(User::factory()->create()->refresh())->json($method, "/api/v1/system/setup{$path}")->assertForbidden();
    $this->getJson('/api/v1/session')->assertJsonPath('isSetupOpen', false);
})->with([['GET', ''], ['PATCH', '/mail'], ['GET', '/mail/check'], ['POST', '/finish']]);

it('offers no setup to a server that is in use already', function () {
    $migration = require glob(database_path('migrations/*_create_setup_state_table.php'))[0];
    $migration->down();
    DB::statement('savepoint without_table');
    $this->getJson('/api/v1/session')->assertOk()->assertJsonPath('isSetupOpen', false);
    DB::statement('rollback to savepoint without_table');
    $migration->up();
    expect(SetupState::query()->sole()->finished_at)->not->toBeNull();

    $migration->down();
    DB::table('memberships')->delete();
    DB::table('users')->delete();
    $migration->up();
    expect(SetupState::query()->sole()->finished_at)->toBeNull();
});

it('proves each step', function () {
    $check = fn (string $step): array => array_values(array_slice($this->getJson("/api/v1/system/setup/{$step}/check")->assertOk()->json('data'), 1));

    expect($check('administrator')[0])->toBe('ok')->and($check('administrator')[1])->toContain($this->office->user->name)
        ->and($check('general')[0])->toBe('ok')->and($check('sign-in')[0])->toBe('ok')
        ->and($check('mail')[0])->toBe('warning')->and($check('updates')[0])->toBe('warning')->and($check('application')[0])->toBe('unknown');

    $directory = FakeDirectory::install()->add('anna');
    expect($check('sign-in'))->toBe(['ok', 'The directory answers and shows its people.']);
    $directory->isDown = true;
    expect($check('sign-in')[0])->toBe('critical');

    $this->putJson('/api/v1/system/settings/mail', ['driver' => 'smtp', 'fromAddress' => 'a@example.com', 'host' => '127.0.0.1', 'port' => 1, 'encryption' => 'none'])->assertOk();
    expect($check('mail'))->toBe(['critical', 'The mail server could not be reached.']);
    $this->getJson('/api/v1/system/setup/nothing/check')->assertNotFound();
});

it('tries the address of the server', function () {
    $try = fn (array $input = []): array => $this->postJson('/api/v1/system/settings/general/test', ['values' => GENERAL, 'input' => $input])->assertOk()->json('data');
    $proof = fn (Request $request) => Http::response(['proof' => AddressProof::of(basename($request->url()))]);
    Http::fakeSequence('monitor.example.com/*')->pushResponse($proof)->push(['proof' => 'x'])->push('<html>')->pushResponse(Http::failedConnection());

    expect($try(['origin' => 'https://Monitor.example.com'])['message'])->toBe('You have this address open right now, so it works.')
        ->and($try())->toMatchArray(['isOk' => true, 'message' => 'The address leads to this server.'])
        ->and($try()['message'])->toBe('Something answers at this address, but it is not this server.')
        ->and($try()['isOk'])->toBeFalse()
        ->and($try()['message'])->toStartWith('Nothing answers');
});

it('answers the proof of an address to everybody and to one shape of question', function () {
    auth()->logout();
    $nonce = AddressProof::nonce();

    $this->getJson("/api/v1/address-proof/{$nonce}")->assertOk()->assertExactJson(['proof' => AddressProof::of($nonce)]);
    $this->getJson('/api/v1/address-proof/short')->assertNotFound();
});

it('gives the command for the updater that fits the host', function (array $hints, string $command) {
    config(['monitor.hints' => $hints]);

    $this->getJson('/api/v1/system/updates')->assertJsonPath('data.updater.command', $command);
})->with([
    'installer' => [['engine' => 'compose'], 'monitor-setup change --updater on'],
    'repository' => [['repository' => 'ghcr.io/owner/watch'], 'curl -fsSL https://github.com/owner/watch/releases/latest/download/install.sh | bash'],
    'hostile' => [['engine' => 'x', 'repository' => 'a/b; rm -rf /'], 'bash install.sh'],
]);

it('names no documentation in the texts of the server and the interface', function () {
    $folders = [app_path(), lang_path(), resource_path()];
    $found = [];

    foreach ($folders as $folder) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS)) as $file) {
            if (! str_contains((string) $file, '__tests__') && preg_match('~\bdocs/|README|\bdocumentation\b|dokumentáci~iu', (string) file_get_contents((string) $file)) === 1) {
                $found[] = (string) $file;
            }
        }
    }

    expect($found)->toBe([]);
});
