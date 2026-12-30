<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Monitor\Laravel\Console\EnvironmentFile;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;

function runCommand(string $name): int
{
    $kernel = app(Kernel::class);
    $input = new ArrayInput(['command' => $name]);

    try {
        $status = $kernel->handle($input, new NullOutput);
    } catch (Throwable $exception) {
        report($exception);
        $status = 1;
    }

    $kernel->terminate($input, $status);

    return $status;
}

it('records a command and its failure', function (): void {
    app(Kernel::class)->rerouteSymfonyCommandEvents();
    Artisan::command('orders:import', fn () => 0);
    Artisan::command('orders:broken', fn () => throw new DomainException('No file'));
    runCommand('orders:import');
    runCommand('orders:broken');
    runCommand('about');

    $commands = $this->delivery()->records('command');

    expect(array_column($commands, 'exit_code', 'name'))->toBe(['orders:import' => 0, 'orders:broken' => 1])
        ->and($commands[1]['exception_preview'])->toBe('No file')
        ->and($this->delivery()->records('exception')[0])->toMatchArray(['execution_source' => 'command', 'trace_id' => $commands[1]['trace_id']]);
});

it('reports a release and the schedule', function (): void {
    Http::fake(['*' => Http::response(['data' => []], 202)]);

    $this->artisan('monitor:deploy', ['release' => 'v2', '--ref' => 'abc'])->expectsOutputToContain('v2')->assertSuccessful();

    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://monitor.example.com/api/deployments'
        && $request['deploy'] === 'v2' && $request['ref'] === 'abc'
        && $request->hasHeader('Authorization', 'Bearer a-token-of-an-environment'));
    expect($this->delivery()->records('monitor-schedule'))->toHaveCount(1);
});

it('announces a release again while the monitor restarts', function (): void {
    Sleep::fake();
    Http::fakeSequence()->pushFailedConnection()->pushStatus(503)->push(['data' => []], 202);

    $this->artisan('monitor:deploy', ['release' => 'v2'])->expectsOutputToContain('knows about release v2')->assertSuccessful();

    Http::assertSentCount(3);
    Sleep::assertSequence([Sleep::for(2)->seconds(), Sleep::for(4)->seconds()]);
});

it('never breaks a deployment', function (): void {
    Sleep::fake();
    Http::fake(['*' => Http::failedConnection()]);

    $this->artisan('monitor:deploy', ['release' => 'v2'])->expectsOutputToContain('cannot be reached')->assertSuccessful();
});

it('explains what is wrong', function (int $status, string $explanation): void {
    Http::fake(['*' => Http::response([], $status)]);
    config(['monitor.socket.address' => '127.0.0.1:1']);

    $this->artisan('monitor:status')->expectsOutputToContain($explanation)->assertFailed();
})->with([[401, 'refuses the token'], [500, 'answers with an error'], [404, 'Something else answers']]);

it('names the part that does not answer', function (): void {
    $server = stream_socket_server('tcp://127.0.0.1:0');
    $this->restart(['monitor.socket' => ['address' => stream_socket_get_name($server, false)]]);
    Http::fake(['*' => Http::response(['token' => 'x'])]);
    Cache::put('monitor:beat', time());

    $this->artisan('monitor:status')
        ->expectsOutputToContain('accepts the token')
        ->expectsOutputToContain('Nothing answers on')
        ->expectsOutputToContain('The scheduler ran')
        ->assertFailed();
});

it('fills an environment file without touching the rest', function (string $lineBreak): void {
    $path = tempnam(sys_get_temp_dir(), 'env');
    file_put_contents($path, implode($lineBreak, ['APP_NAME=Shop', 'MONITOR_URL=', 'OTHER=1', '']));
    $file = new EnvironmentFile($path);
    $file->fill(['MONITOR_URL' => 'https://monitor.example.com', 'MONITOR_TOKEN' => 'a b$c']);
    $file->fill(['MONITOR_URL' => 'https://other.example.com', 'MONITOR_TOKEN' => '']);

    expect(file_get_contents($path))->toBe(implode($lineBreak, [
        'APP_NAME=Shop', 'MONITOR_URL=https://monitor.example.com', 'OTHER=1', '', 'MONITOR_TOKEN="a b\$c"', '',
    ]));
    unlink($path);
})->with(["\n", "\r\n"]);

it('installs itself by asking for two values', function (): void {
    $this->restart(['monitor.token' => '', 'monitor.url' => '']);
    Http::fake(['*' => Http::response(['token' => 'x'])]);
    $folder = sys_get_temp_dir().'/monitor-install-'.bin2hex(random_bytes(4));
    mkdir($folder);
    file_put_contents("{$folder}/.env", "APP_NAME=Shop\n");
    file_put_contents("{$folder}/.env.example", "APP_NAME=\n");
    app()->useEnvironmentPath($folder);
    app()->loadEnvironmentFrom('.env');

    try {
        $this->artisan('monitor:install')
            ->expectsQuestion('The address of the monitor', 'https://monitor.example.com')
            ->expectsQuestion('The token of this environment', 'a-new-token')
            ->expectsOutputToContain('accepts the token')
            ->run();

        expect(file_get_contents("{$folder}/.env"))->toBe("APP_NAME=Shop\n\nMONITOR_URL=https://monitor.example.com\nMONITOR_TOKEN=a-new-token\n")
            ->and(file_get_contents("{$folder}/.env.example"))->toBe("APP_NAME=\n\nMONITOR_URL=\nMONITOR_TOKEN=\n")
            ->and(is_file(config_path('monitor.php')))->toBeTrue();
        Http::assertSent(fn (Request $request): bool => $request->hasHeader('Authorization', 'Bearer a-new-token'));
    } finally {
        @unlink(config_path('monitor.php'));
        array_map(unlink(...), ["{$folder}/.env", "{$folder}/.env.example"]);
        rmdir($folder);
    }
});
