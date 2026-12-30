<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Models\UpdateRun;
use App\Models\UpdateStatus;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Api\Office;

require_once __DIR__.'/helpers.php';

beforeEach(function (): void {
    $this->travelTo('2027-01-04T03:30:00Z');
    config(['monitor.version' => '1.9.0']);
});

it('is closed to everybody but administrators', function (string $method, string $path): void {
    $this->json($method, UPDATES.$path)->assertUnauthorized();
    $this->actingAs(Office::open()->user)->json($method, UPDATES.$path)->assertForbidden();
})->with([['GET', ''], ['POST', '/check'], ['POST', '/install'], ['DELETE', '/run']]);

it('shows an installation without an updater', function (): void {
    $this->actingAs(administrator())->getJson(UPDATES)->assertOk()->assertExactJson(['data' => [
        'version' => '1.9.0', 'isReleased' => true,
        'updater' => ['isConnected' => false, 'seenAt' => null, 'engine' => null, 'version' => null, 'command' => 'bash install.sh'],
        'available' => null, 'checkedAt' => null, 'checkError' => null, 'isChecking' => false, 'nextWindowAt' => null, 'run' => null, 'runs' => [],
    ]]);
    $this->postJson(UPDATES.'/check')->assertUnprocessable();
    $this->postJson(UPDATES.'/install', ['version' => '1.10.0'])->assertUnprocessable()->assertJsonValidationErrors('version');
    $this->getJson('/api/v1/system/status')->assertJsonPath('data.startedChecks.8.status', 'unknown');
});

it('installs a version that a person asked for', function (): void {
    $user = administrator();
    $this->actingAs($user);
    expect(poll()['action'])->toBe('check')->and(offer('1.10.0'))->toBe(0)
        ->and(poll())->toBe(['action' => 'none', 'runId' => null, 'version' => null, 'keepsBackups' => 5]);

    $this->getJson(UPDATES)->assertJsonPath('data.available', ['version' => '1.10.0', 'notes' => '- New', 'publishedAt' => '2027-01-01T10:00:00Z'])
        ->assertJsonPath('data.updater', ['isConnected' => true, 'seenAt' => '2027-01-04T03:30:00Z', 'engine' => 'quadlet', 'version' => '1.0.0', 'command' => null]);
    $this->postJson(UPDATES.'/install', ['version' => '1.11.0'])->assertUnprocessable();
    $this->postJson(UPDATES.'/install', ['version' => ['x']])->assertUnprocessable();
    $this->postJson(UPDATES.'/install', ['version' => '1.10.0'])->assertOk()->assertJsonPath('data.run.status', 'waiting')
        ->assertJsonPath('data.run.requestedBy', ['id' => $user->id, 'name' => $user->name])->assertJsonPath('data.run.startedAt', null);
    $this->postJson(UPDATES.'/install', ['version' => '1.10.0'])->assertUnprocessable();

    $run = latestRun();
    expect(poll())->toBe(['action' => 'install', 'runId' => $run->id, 'version' => '1.10.0', 'keepsBackups' => 5])->and(poll()['action'])->toBe('none');
    $this->deleteJson(UPDATES.'/run')->assertUnprocessable();
    expect(sendReport($run->id, 'running', 'download'))->toBe(0)
        ->and(sendReport($run->id, 'running', 'prepare', ['backup' => ['name' => 'monitor-1.dump', 'bytes' => 5_000_000_000]]))->toBe(0)
        ->and(sendReport($run->id, 'running', 'backup'))->toBe(0);
    $this->getJson(UPDATES)->assertJsonPath('data.run.step', 'prepare')->assertJsonPath('data.run.backup', ['name' => 'monitor-1.dump', 'bytes' => 5_000_000_000]);

    config(['monitor.version' => '1.10.0']);
    expect(sendReport($run->id, 'succeeded', 'verify'))->toBe(0)->and(sendReport($run->id, 'succeeded', 'verify'))->toBe(0)
        ->and(sendReport($run->id, 'failed', 'verify'))->toBe(0)->and(sendReport($run->id, 'running', 'verify'))->toBe(0);
    $this->getJson(UPDATES)->assertJsonPath('data.run', null)->assertJsonPath('data.available', null)
        ->assertJsonPath('data.runs.0.status', 'succeeded')->assertJsonPath('data.runs.0.from', '1.9.0');
    expect(AuditEntry::query()->orderBy('id')->pluck('actor_id', 'action')->all())->toBe(['update.requested' => $user->id, 'update.finished' => null]);
});

it('orders a check for a person and every six hours', function (): void {
    $this->actingAs(administrator());
    poll();
    offer('1.10.0');
    $this->postJson(UPDATES.'/check')->assertOk()->assertJsonPath('data.isChecking', true);
    expect(poll()['action'])->toBe('check')->and(tell('available', ['error' => 'The registry <b>refused</b>']))->toBe(0);
    $this->getJson(UPDATES)->assertJsonPath('data.isChecking', false)->assertJsonPath('data.checkError', 'The registry <b>refused</b>')
        ->assertJsonPath('data.available.version', '1.10.0');
    expect(poll()['action'])->toBe('none');

    $this->travel(361)->minutes();
    $this->getJson(UPDATES)->assertJsonPath('data.updater.isConnected', false);
    expect(poll()['action'])->toBe('check');
});

it('offers neither an older version nor a pre release', function (string $running, string $found, ?string $offered): void {
    config(['monitor.version' => $running]);
    poll();
    offer($found);

    $this->actingAs(administrator())->getJson(UPDATES)->assertJsonPath('data.available.version', $offered);
})->with([
    ['1.9.0', '1.10.0', '1.10.0'], ['1.10.0', '1.9.0', null], ['1.10.0', '1.10.0', null], ['1.9.0', '2.0.0-rc.1', null],
    ['2.0.0-rc.1', '2.0.0', '2.0.0'], ['v1.9.0', '1.10.0', '1.10.0'], ['dev', '1.0.0', '1.0.0'], ['dev', '1.0.0-rc.1', null],
]);

it('updates itself once inside the window', function (): void {
    runAutomatically();
    $this->travelTo('2027-01-04T02:00:00Z');
    poll();
    offer('1.10.0');
    expect(poll()['action'])->toBe('none');
    $this->actingAs(administrator())->getJson(UPDATES)->assertJsonPath('data.nextWindowAt', '2027-01-04T03:00:00Z');

    $this->travelTo('2027-01-04T03:00:00Z');
    $order = poll();
    expect($order['action'])->toBe('install')->and($order['version'])->toBe('1.10.0');
    sendReport($order['runId'], 'returned', 'verify', ['message' => "It did not answer\u{0007}"]);
    expect(poll()['action'])->toBe('none')->and(latestRun()->message)->toBe('It did not answer');
    $this->getJson(UPDATES)->assertJsonPath('data.runs.0.trigger', 'automatic')->assertJsonPath('data.runs.0.requestedBy', null)
        ->assertJsonPath('data.runs.0.status', 'returned');
    $this->getJson('/api/v1/system/status')->assertJsonPath('data.startedChecks.8.status', 'warning')->assertJsonPath('data.startedChecks.8.value', '1.10.0');

    offer('1.10.1');
    expect(poll()['version'])->toBe('1.10.1');
    sendReport(latestRun()->id, 'succeeded', 'verify');
    expect(poll()['action'])->toBe('none', 'somebody went back by hand');
    $this->postJson(UPDATES.'/install', ['version' => '1.10.1'])->assertOk();
    expect(AuditEntry::query()->orderBy('id')->pluck('action')->all())->toBe(['update.requested', 'update.returned', 'update.requested', 'update.finished', 'update.requested'])
        ->and(AuditEntry::query()->whereNotNull('actor_id')->count())->toBe(1);
});

it('replaces an unreleased build only by hand', function (): void {
    config(['monitor.version' => 'dev']);
    runAutomatically();
    poll();
    offer('1.0.0');
    expect(poll()['action'])->toBe('none');

    $this->actingAs(administrator())->getJson(UPDATES)->assertJsonPath('data.isReleased', false)->assertJsonPath('data.nextWindowAt', null);
    $this->postJson(UPDATES.'/install', ['version' => '1.0.0'])->assertOk()->assertJsonPath('data.run.from', 'dev');
    expect(poll()['action'])->toBe('install');
});

it('cancels a waiting run and may take the version again', function (): void {
    $this->actingAs(administrator());
    poll();
    offer('1.10.0');
    $this->deleteJson(UPDATES.'/run')->assertUnprocessable();
    $this->postJson(UPDATES.'/install', ['version' => '1.10.0'])->assertOk();
    $this->deleteJson(UPDATES.'/run')->assertOk()->assertJsonPath('data.run', null)->assertJsonPath('data.runs', []);
    $this->postJson(UPDATES.'/install', ['version' => '1.10.0'])->assertOk();

    expect(AuditEntry::query()->orderBy('id')->pluck('action')->all())->toBe(['update.requested', 'update.cancelled', 'update.requested']);
});

it('gives a lost order again', function (): void {
    runAutomatically();
    poll();
    offer('1.10.0');
    $order = poll();
    expect(poll()['action'])->toBe('none');
    $this->travel(3)->minutes();
    expect(poll())->toBe($order);
    sendReport($order['runId'], 'running', 'download');
    $this->travel(3)->minutes();
    expect(poll()['action'])->toBe('none')->and(UpdateRun::query()->count())->toBe(1);
});

it('ends a run without news and lets a late result correct it', function (): void {
    $this->actingAs(administrator());
    poll();
    offer('1.10.0');
    $this->postJson(UPDATES.'/install', ['version' => '1.10.0'])->assertOk();
    poll();
    $run = latestRun();
    sendReport($run->id, 'running', 'download');
    $this->travel(29)->minutes();
    $this->getJson(UPDATES)->assertJsonPath('data.run.id', $run->id);
    $this->travel(5)->minutes();
    $this->getJson(UPDATES)->assertJsonPath('data.run', null)->assertJsonPath('data.runs.0.status', 'failed')->assertJsonPath('data.runs.0.finishedAt', '2027-01-04T04:00:00Z')
        ->assertJsonPath('data.runs.0.message', 'The updater sent no news for 30 minutes. Look at its log on the host.');
    expect(AuditEntry::query()->latest('id')->first()->only('action', 'actor_id'))->toBe(['action' => 'update.failed', 'actor_id' => null]);

    sendReport($run->id, 'running', 'switch');
    expect($run->refresh()->status->value)->toBe('failed');
    sendReport($run->id, 'succeeded', 'verify');
    expect($run->refresh()->status->value)->toBe('succeeded');
});

it('keeps the end of an abandoned run when the wish behind it is refused', function (): void {
    $this->actingAs(administrator());
    poll();
    offer('1.10.0');
    $this->postJson(UPDATES.'/install', ['version' => '1.10.0'])->assertOk();
    $this->travel(31)->minutes();

    $this->deleteJson(UPDATES.'/run')->assertUnprocessable();
    expect(latestRun()->status->value)->toBe('failed');
});

it('lets two requests wait for each other', function (): void {
    config(['database.connections.second' => config('database.connections.pgsql')]);
    $second = DB::connection('second');
    $second->beginTransaction();
    $this->actingAs(administrator());
    UpdateStatus::query()->toBase()->count();

    try {
        $second->table('update_status')->lockForUpdate()->first();
        DB::statement("set local lock_timeout = '200ms'");
        $this->withoutExceptionHandling();
        expect(fn () => $this->postJson(UPDATES.'/check'))->toThrow(QueryException::class, 'lock timeout');
    } finally {
        $second->rollBack();
        $second->disconnect();
    }
});

it('never holds two open runs', function (): void {
    $row = ['from_version' => '1.0.0', 'to_version' => '1.1.0', 'status' => 'waiting', 'trigger' => 'person', 'reported_at' => now()];
    DB::table('update_runs')->insert($row);

    expect(fn () => DB::table('update_runs')->insert([...$row, 'status' => 'running']))->toThrow(QueryException::class, 'update_runs_one_open');
});

it('refuses a wrong poll', function (array $options): void {
    $this->artisan('monitor:update:poll', $options)->assertExitCode(2);
    expect(UpdateStatus::query()->sole()->seen_at)->toBeNull();
})->with([[[]], [['--engine' => 'docker', '--updater-version' => '1.0.0']], [['--engine' => 'compose']], [['--engine' => 'compose', '--updater-version' => 'a b']]]);

it('refuses a wrong find and ends the check', function (mixed $input): void {
    expect(tell('available', $input))->toBe(2);
    $status = UpdateStatus::query()->sole();
    expect($status->available_version)->toBeNull()->and($status->check_error)->not->toBeNull()->and($status->checked_at)->not->toBeNull();
})->with([
    'nothing' => '', 'no JSON' => '{', 'a number' => '1', 'too long' => str_repeat(' ', 262_145), 'no version' => [['notes' => 'x']],
    'dev' => [['version' => 'dev']], 'a command' => [['version' => '1.0.0; rm']], 'a list' => [['version' => ['1.0.0']]],
    'a digest' => [['version' => '1.0.0', 'digest' => 'sha256:x']], 'a date' => [['version' => '1.0.0', 'publishedAt' => 'soon']], 'notes' => [['version' => '1.0.0', 'notes' => ['x']]],
]);

it('refuses a wrong report and changes nothing', function (mixed $input): void {
    runAutomatically();
    poll();
    offer('1.10.0');
    $run = poll()['runId'];
    expect(tell('report', $input, ['run' => $run]))->toBe(2)->and(latestRun()->step)->toBeNull()->and(latestRun()->status->value)->toBe('running');
})->with([
    'nothing' => '', 'no status' => [['step' => 'backup']], 'waiting' => [['status' => 'waiting', 'step' => 'backup']], 'no step' => [['status' => 'running']],
    'another step' => [['status' => 'running', 'step' => 'dance']], 'a path' => [['status' => 'running', 'step' => 'backup', 'backup' => ['name' => '../x', 'bytes' => 1]]],
    'bytes' => [['status' => 'running', 'step' => 'backup', 'backup' => ['name' => 'x', 'bytes' => -1]]], 'half a backup' => [['status' => 'running', 'step' => 'backup', 'backup' => ['name' => 'x']]],
]);

it('refuses a report about no run', function (string $run): void {
    expect(tell('report', ['status' => 'failed'], ['run' => $run]))->toBe(2);
})->with(['999999', '0', 'x', '99999999999999999999']);

it('takes long and broken text without losing the report', function (): void {
    runAutomatically();
    poll();
    offer('1.10.0');
    $run = poll()['runId'];

    expect(tell('report', '{"status":"failed","message":"bad '."\xff".str_repeat('x', 9000).'","backup":{}}', ['run' => $run]))->toBe(0)
        ->and(mb_strlen((string) latestRun()->message))->toBe(2000)->and(latestRun()->backup_name)->toBeNull();
});

it('checks its settings', function (array $change, array $errors): void {
    $url = '/api/v1/system/settings/updates';
    $values = ['isAutomatic' => true, 'startsAt' => '23:30', 'windowHours' => 4, 'days' => [1, 7], 'keepsBackups' => 3];
    $this->actingAs(administrator())->putJson($url, $values)->assertOk()->assertJsonPath('data.values', $values);
    $this->putJson($url, [...$values, ...$change])->assertUnprocessable()->assertOnlyJsonValidationErrors($errors);
    expect(poll()['keepsBackups'])->toBe(3);
})->with([
    [['startsAt' => '24:00'], ['startsAt']], [['startsAt' => null], ['startsAt']], [['windowHours' => 25], ['windowHours']],
    [['days' => [0]], ['days.0']], [['days' => [2, 2]], ['days.0', 'days.1']], [['days' => ['2']], ['days.0']], [['keepsBackups' => 0], ['keepsBackups']],
]);
