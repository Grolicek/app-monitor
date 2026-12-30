<?php

declare(strict_types=1);

use App\Core\Enums\ServiceStatus;
use App\Core\Http\HostResolver;
use App\Modules\Checks\CheckFailure;
use App\Modules\Checks\Checks\HttpCheck;
use App\Modules\Checks\Http\PageFetcher;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Support\FixedHostResolver;
use Tests\Support\LocalServer;

beforeEach(fn () => Http::preventStrayRequests());

it('compares the status and the text', function (array $config, int $status, ServiceStatus $expected) {
    Http::fake(['shop.example.com/*' => Http::response('Welcome to the shop', $status)]);

    $result = app(HttpCheck::class)->run(['url' => 'https://shop.example.com/', ...$config]);

    expect($result->status)->toBe($expected)
        ->and($result->summary)->toContain((string) $status)->not->toContain('Welcome');
})->with([
    [[], 200, ServiceStatus::Ok],
    [[], 500, ServiceStatus::Critical],
    [['expectedStatus' => 401], 401, ServiceStatus::Ok],
    [['expectedText' => 'Welcome'], 200, ServiceStatus::Ok],
    [['expectedText' => 'Goodbye'], 200, ServiceStatus::Critical],
]);

it('follows relative redirects', function () {
    Http::fake([
        'shop.example.com/old/page' => Http::response(status: 302, headers: ['Location' => '../new']),
        'shop.example.com/new' => Http::response('ok'),
    ]);

    expect(app(HttpCheck::class)->run(['url' => 'https://shop.example.com/old/page'])->status)->toBe(ServiceStatus::Ok);
});

it('does not follow a redirect that is the expected answer', function () {
    Http::fake(['shop.example.com/*' => Http::response(status: 301, headers: ['Location' => 'https://other.example.com'])]);

    expect(app(HttpCheck::class)->run(['url' => 'https://shop.example.com/', 'expectedStatus' => 301])->status)->toBe(ServiceStatus::Ok);
    Http::assertSentCount(1);
});

it('never follows a redirect to a forbidden address', function (string $location) {
    $this->app->instance(HostResolver::class, new FixedHostResolver(['inside.example.com' => ['169.254.169.254']]));
    Http::fake(['*' => Http::response(status: 302, headers: ['Location' => $location])]);

    expect(fn () => app(HttpCheck::class)->run(['url' => 'https://shop.example.com/']))->toThrow(CheckFailure::class);
    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request) => $request->url() === 'https://shop.example.com/');
})->with([
    'http://169.254.169.254/latest/meta-data',
    'https://inside.example.com/',
    'file:///etc/passwd',
    'gopher://shop.example.com/',
    '//169.254.169.254/',
    'http://[::ffff:169.254.169.254]/',
]);

it('refuses private networks when they are turned off', function () {
    config(['monitor.network.allow_private' => false]);
    Http::fake();

    expect(fn () => app(HttpCheck::class)->run(['url' => 'http://10.0.0.5/']))->toThrow(CheckFailure::class, 'private network');
    Http::assertNothingSent();
});

it('stops after five redirects', function () {
    Http::fake(['*' => Http::response(status: 302, headers: ['Location' => '/again'])]);

    expect(fn () => app(HttpCheck::class)->run(['url' => 'https://shop.example.com/']))->toThrow(CheckFailure::class, 'too many');
    Http::assertSentCount(6);
});

it('explains a failed connection in plain words', function (string $message, string $expected) {
    Http::fake(fn () => throw new ConnectionException($message));

    expect(fn () => app(HttpCheck::class)->run(['url' => 'https://shop.example.com/']))->toThrow(CheckFailure::class, $expected);
})->with([
    ['cURL error 28: Operation timed out', 'No answer arrived in time.'],
    ['cURL error 7: Failed to connect', 'The connection was refused.'],
    ['cURL error 60: SSL certificate problem', 'The secure connection failed, for example because of an invalid certificate.'],
]);

it('keeps only the first megabyte of an answer', function () {
    Http::allowStrayRequests();
    $server = new LocalServer('endless-server.php');
    $page = app(PageFetcher::class)->fetch("http://127.0.0.1:{$server->port}/", 10);

    expect($page->status)->toBe(200)->and(strlen($page->body))->toBe(1_000_000);
});
