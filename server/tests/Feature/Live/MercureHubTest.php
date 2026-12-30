<?php

declare(strict_types=1);

use App\Modules\Live\Hub;
use App\Modules\Live\LiveKeys;
use App\Modules\Live\MercureHub;
use App\Modules\Live\NoHub;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

beforeEach(function () {
    $this->rest = storage_path('framework/testing/live-rest-'.bin2hex(random_bytes(4)));
    $this->hub = fn (string $address): MercureHub => app()->make(MercureHub::class, ['address' => $address, 'restFile' => $this->rest]);
});

afterEach(fn () => @unlink($this->rest));

it('publishes privately with a short lived key', function () {
    Http::fake(['hub.test/*' => Http::response('urn:uuid:1')]);

    expect(($this->hub)('http://hub.test/mercure')->publish(['workspaces/1', 'members/7'], '{}'))->toBeTrue();

    Http::assertSent(function (Request $request): bool {
        $claims = JWT::decode(substr($request->header('Authorization')[0], 7), new Key(app(LiveKeys::class)->publisher, 'HS256'));

        return $request->body() === 'topic=workspaces%2F1&topic=members%2F7&data=%7B%7D&private=on'
            && $request->hasHeader('Content-Type', 'application/x-www-form-urlencoded')
            && $claims->authorization_details[0]->actions === ['publish']
            && $claims->exp - $claims->iat === 60;
    });
});

it('leaves a dead hub alone for a while and then tries again', function () {
    Log::spy();
    $hub = ($this->hub)('http://127.0.0.1:9/mercure');
    $startedAt = hrtime(true);

    expect($hub->publish(['workspaces/1'], '{}'))->toBeFalse()
        ->and($hub->isReady())->toBeFalse();

    foreach (range(1, 50) as $ignored) {
        $hub->publish(['workspaces/1'], '{}');
    }

    expect((hrtime(true) - $startedAt) / 1e9)->toBeLessThan(1.5);
    Log::shouldHaveReceived('warning')->once();

    touch($this->rest, time() - 1);
    expect($hub->isReady())->toBeTrue();
});

it('needs an address', function () {
    config(['monitor.live.hub' => null]);
    expect(app(Hub::class))->toBeInstanceOf(NoHub::class);

    config(['monitor.live.hub' => 'http://web:8082/.well-known/mercure']);
    expect(app(Hub::class))->toBeInstanceOf(MercureHub::class);
});
