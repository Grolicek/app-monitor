<?php

declare(strict_types=1);

use App\Models\SetupState;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;

const CODE = 'J3v_x8Rk2mQ-7LwZ0aTgYbNcEdUfHiSo5pVq1rXsMtA';

const FIRST_PERSON = [
    'workspaceName' => 'Night Shift', 'name' => 'Anna', 'email' => 'anna@example.com',
    'password' => 'a-long-password', 'password_confirmation' => 'a-long-password', 'timezone' => 'Europe/Bratislava',
];

function printedLink(): string
{
    Artisan::call('monitor:setup-link');

    return trim(Artisan::output());
}

function printedCode(): string
{
    return explode('#code=', printedLink())[1];
}

it('opens the setup only to a person with the code of the installer', function () {
    config(['monitor.setup.code' => CODE]);

    $this->getJson('/api/v1/setup')->assertOk()->assertJson(['data' => ['isRequired' => true, 'needsCode' => true, 'isCodeReady' => true]]);
    $this->postJson('/api/v1/setup', FIRST_PERSON)->assertForbidden()->assertJsonPath('code', 'setup_code_required');
    $this->postJson('/api/v1/setup/code', ['code' => strrev(CODE)])->assertUnprocessable()->assertJsonValidationErrorFor('code');
    $this->postJson('/api/v1/setup', FIRST_PERSON)->assertForbidden();
    expect(User::query()->count())->toBe(0);

    $this->postJson('/api/v1/setup/code', ['code' => ' '.CODE.' '])->assertNoContent();
    $this->getJson('/api/v1/setup')->assertJsonPath('data.needsCode', false);
    $this->postJson('/api/v1/setup', FIRST_PERSON)->assertNoContent();

    expect(User::query()->sole())->is_administrator->toBeTrue()->and(User::query()->sole()->workspaces()->sole()->timezone)->toBe('Europe/Bratislava');
});

it('is void after the first administrator', function () {
    config(['monitor.setup.code' => CODE]);
    $this->postJson('/api/v1/setup/code', ['code' => CODE])->assertNoContent();
    $this->postJson('/api/v1/setup', FIRST_PERSON)->assertNoContent();

    $this->postJson('/api/v1/setup/code', ['code' => CODE])->assertNotFound();
    $this->postJson('/api/v1/setup', [...FIRST_PERSON, 'email' => 'eve@example.com'])->assertNotFound();
    $this->getJson('/api/v1/setup')->assertJsonPath('data', ['isRequired' => false, 'needsCode' => false, 'isCodeReady' => false, 'command' => null]);
    $this->artisan('monitor:setup-link')->expectsOutputToContain('The setup is finished')->assertExitCode(1);
});

it('names the command when there is no code, and prints a link with a fresh one', function () {
    config(['app.url' => 'https://monitor.example.com', 'monitor.hints.engine' => 'quadlet']);
    $this->getJson('/api/v1/setup')->assertJsonPath('data.isCodeReady', false)->assertJsonPath('data.command', 'monitor-setup link');
    expect($this->postJson('/api/v1/setup/code', ['code' => CODE])->assertUnprocessable()->json('errors.code.0'))->toContain('monitor-setup link');

    $link = printedLink();
    expect($link)->toMatch('~^https://monitor\.example\.com/setup#code=[A-Za-z0-9_-]{43}$~');
    $code = explode('#code=', $link)[1];
    expect(SetupState::query()->sole()->code_digest)->not->toContain($code);
    $this->postJson('/api/v1/setup/code', ['code' => $code])->assertNoContent();
    $this->postJson('/api/v1/setup', FIRST_PERSON)->assertNoContent();
    expect(SetupState::query()->sole()->code_digest)->toBeNull();
});

it('forgets the session of a code that a new one replaces', function () {
    $this->postJson('/api/v1/setup/code', ['code' => printedCode()])->assertNoContent();
    $new = printedCode();

    $this->postJson('/api/v1/setup', FIRST_PERSON)->assertForbidden();
    $this->postJson('/api/v1/setup/code', ['code' => $new])->assertNoContent();
    $this->postJson('/api/v1/setup', FIRST_PERSON)->assertNoContent();
});

it('takes a code that could be guessed for none', function (mixed $code) {
    config(['monitor.setup.code' => $code]);

    $this->getJson('/api/v1/setup')->assertJsonPath('data.isCodeReady', false);
    $this->postJson('/api/v1/setup/code', ['code' => $code])->assertUnprocessable();
    $this->postJson('/api/v1/setup', FIRST_PERSON)->assertForbidden();
})->with(['', 'short', '1234567890', CODE."\n"]);

it('refuses hostile input without a failure', function (mixed $code) {
    config(['monitor.setup.code' => CODE]);

    $this->postJson('/api/v1/setup/code', ['code' => $code])->assertUnprocessable()->assertJsonValidationErrorFor('code');
})->with([[null], [['a' => CODE]], [[CODE]], [true], [str_repeat('x', 100_000)]]);

it('slows down whoever guesses, and never writes the code to the log', function () {
    config(['monitor.setup.code' => CODE]);
    Log::spy();

    foreach (range(1, 10) as $ignored) {
        $this->postJson('/api/v1/setup/code', ['code' => 'wrong'])->assertUnprocessable();
    }

    $this->postJson('/api/v1/setup/code', ['code' => CODE])->assertTooManyRequests();
    Log::shouldNotHaveReceived('info');
    Log::shouldNotHaveReceived('error');
});

it('gives the session a new id with the code', function () {
    config(['monitor.setup.code' => CODE]);
    $this->getJson('/api/v1/setup');
    $before = session()->getId();
    $this->postJson('/api/v1/setup/code', ['code' => CODE])->assertNoContent();

    expect(session()->getId())->not->toBe($before);
});
