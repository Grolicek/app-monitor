<?php

declare(strict_types=1);

use Monitor\Laravel\Sending\LocalSocket;

function restMarker(): string
{
    $marker = sys_get_temp_dir().'/monitor-rest-'.getmypid();
    @unlink($marker);

    return $marker;
}

it('writes one framed message without waiting for the answer', function (): void {
    $server = stream_socket_server('tcp://127.0.0.1:0');
    $socket = new LocalSocket(stream_socket_get_name($server, false), 'secret', 0.5, restMarker());

    expect($socket->send('[{"t":"log"}]'))->toBeTrue();
    $received = stream_get_contents(stream_socket_accept($server, 1));

    expect($received)->toBe('24:v1:'.substr(hash('xxh128', 'secret'), 0, 7).':[{"t":"log"}]');
});

it('gives up in time when the agent accepts nothing', function (): void {
    $server = stream_socket_server('tcp://127.0.0.1:0');
    $marker = restMarker();
    $address = stream_socket_get_name($server, false);
    $longestClose = PHP_OS_FAMILY === 'Windows' ? 0.6 : 0.0;
    $startedAt = microtime(true);
    $isSent = (new LocalSocket($address, 'secret', 0.1, $marker))->send(str_repeat('x', 16_000_000));

    expect($isSent)->toBeFalse()
        ->and(microtime(true) - $startedAt)->toBeLessThan(0.4 + $longestClose)
        ->and(is_file($marker))->toBeTrue()
        ->and((new LocalSocket($address, 'secret', 0.1, $marker))->send('[]'))->toBeFalse();

    unlink($marker);
});

it('rests after a failure', function (): void {
    $socket = new LocalSocket('127.0.0.1:1', 'secret', 0.05, $marker = restMarker());
    $socket->send('[]');
    $startedAt = microtime(true);

    foreach (range(1, 100) as $ignored) {
        expect($socket->send('[]'))->toBeFalse();
    }

    expect(microtime(true) - $startedAt)->toBeLessThan(0.05)
        ->and($socket->isAlive())->toBeFalse();
    @unlink($marker);
});
