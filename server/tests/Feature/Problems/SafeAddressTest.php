<?php

declare(strict_types=1);

namespace Tests\Feature\Problems;

use App\Core\Http\HostResolver;
use App\Core\Http\SafeAddress;
use InvalidArgumentException;
use Tests\Support\FixedHostResolver;

function assertAddress(string $url): void
{
    app(SafeAddress::class)->assertAllowed($url);
}

it('always blocks link local, metadata and unusual addresses', function (string $url): void {
    app()->instance(HostResolver::class, new FixedHostResolver([
        'metadata.example.com' => ['93.184.215.14', '169.254.169.254'],
        'nowhere.example.com' => [],
    ]));

    expect(fn () => assertAddress($url))->toThrow(InvalidArgumentException::class);
})->with([
    'http://169.254.169.254/latest/meta-data',
    'http://[fe80::1]/',
    'http://[fd00:ec2::254]/',
    'http://[::ffff:169.254.169.254]/',
    'http://[64:ff9b::a9fe:a9fe]/',
    'http://100.100.100.200/',
    'http://0.0.0.0/',
    'http://2852039166/',
    'http://0xa9.0xfe.0xa9.0xfe/',
    'http://169.254.43518/',
    'http://metadata.example.com/',
    'http://nowhere.example.com/',
    'http://user:pass@example.com/',
    'ftp://example.com/',
    'file:///etc/passwd',
    'http://example.com\\@169.254.169.254/',
    'http://example.com./',
    'http://exämple.com/',
    'nonsense',
    '',
]);

it('allows private networks unless they are switched off', function (string $url): void {
    app()->instance(HostResolver::class, new FixedHostResolver(['inside.example.com' => ['10.0.0.5']]));
    assertAddress($url);

    config()->set('monitor.network.allow_private', false);
    expect(fn () => assertAddress($url))->toThrow(InvalidArgumentException::class);
})->with([
    'http://10.1.2.3/', 'http://192.168.1.1:8080/', 'http://172.16.0.1/', 'http://127.0.0.1/', 'http://localhost/',
    'http://[::1]/', 'http://[fd12::1]/', 'http://[::ffff:10.0.0.1]/', 'https://inside.example.com/hook',
]);

it('allows public addresses', function (): void {
    config()->set('monitor.network.allow_private', false);
    assertAddress('https://example.com/hook');
    assertAddress('https://93.184.215.14:8443/hook');
})->throwsNoExceptions();
