<?php

declare(strict_types=1);

use App\Core\Enums\MemberRole;
use App\Models\Membership;
use App\Models\User;
use App\Modules\Live\LiveKeys;
use App\Modules\Live\LiveTokens;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Api\Office;

beforeEach(function () {
    Http::fake();
    config(['monitor.live.hub' => 'http://web:8082/.well-known/mercure']);
    $this->topics = function (TestResponse $answer): array {
        $token = $answer->getCookie('monitor_live', false)->getValue();
        $claims = JWT::decode($token, new Key(app(LiveKeys::class)->subscriber, 'HS256'));

        return array_column($claims->authorization_details[0]->topics, 'match');
    };
});

it('opens only the workspaces that the person joined', function () {
    $office = Office::open();
    $foreign = Office::open('foreign');
    Membership::query()->create(['workspace_id' => $foreign->workspace->id, 'user_id' => $office->user->id, 'role' => MemberRole::Viewer, 'invited_at' => now()]);

    $answer = $this->actingAs($office->user)->postJson('/api/v1/live')->assertOk();
    $answer->assertExactJson(['data' => ['url' => '/.well-known/mercure?match=*', 'renewAfterSeconds' => 120]]);

    expect(($this->topics)($answer))->toBe(["workspaces/{$office->workspace->id}"]);
});

it('keeps the token away from scripts, from other sites and from the answer', function () {
    $this->travelTo('2026-05-05 10:30:00');
    $answer = $this->actingAs(Office::open()->user)->postJson('https://localhost/api/v1/live');
    $cookie = $answer->getCookie('monitor_live', false);

    expect($cookie->isHttpOnly())->toBeTrue()
        ->and($cookie->isSecure())->toBeTrue()
        ->and($cookie->getSameSite())->toBe('strict')
        ->and($cookie->getPath())->toBe('/.well-known/mercure')
        ->and($cookie->getExpiresTime() - now()->timestamp)->toBe(LiveTokens::SUBSCRIBER_SECONDS)
        ->and($answer->getContent())->not->toContain($cookie->getValue());
});

it('gives nothing after a removal, to a guest and to a person without a workspace', function () {
    $this->postJson('/api/v1/live')->assertUnauthorized();

    $office = Office::open();
    $office->workspace->memberships()->delete();
    $this->actingAs($office->user)->postJson('/api/v1/live')->assertExactJson(['data' => null])->assertCookieMissing('monitor_live');
    $this->actingAs(User::factory()->create())->postJson('/api/v1/live')->assertExactJson(['data' => null]);
});

it('answers without a stream when no hub is set', function () {
    config(['monitor.live.hub' => '']);

    $this->actingAs(Office::open()->user)->postJson('/api/v1/live')->assertExactJson(['data' => null]);
});

it('takes the cookie back at the sign out', function () {
    $this->actingAs(Office::open()->user)->post('/logout')->assertCookieExpired('monitor_live');
});

it('derives different keys for reading and publishing, from the own key when there is one', function () {
    $derived = LiveKeys::from(null, 'base64:application');
    $own = LiveKeys::from('own', 'base64:application');

    expect($derived->publisher)->not->toBe($derived->subscriber)
        ->and(LiveKeys::from('', 'base64:application'))->toEqual($derived)
        ->and($own->publisher)->not->toBe($derived->publisher);
});
