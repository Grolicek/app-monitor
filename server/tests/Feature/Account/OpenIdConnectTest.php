<?php

declare(strict_types=1);

use App\Core\Enums\MemberRole;
use App\Models\Membership;
use App\Models\User;
use App\Models\Workspace;
use Firebase\JWT\JWT;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;

const ISSUER = 'https://id.example.com';

/**
 * PHP on Windows needs the path of an OpenSSL configuration to create a key.
 */
function signingKey(): OpenSSLAsymmetricKey
{
    static $key = null;

    if ($key === null) {
        $configuration = tempnam(sys_get_temp_dir(), 'openssl');
        file_put_contents($configuration, "[req]\ndistinguished_name = name\n[name]\n");
        $key = openssl_pkey_new(['config' => $configuration, 'private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        unlink($configuration);
    }

    return $key;
}

function encodeUrlSafe(string $bytes): string
{
    return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
}

function provider(callable $idToken): void
{
    $rsa = openssl_pkey_get_details(signingKey())['rsa'];
    Http::preventStrayRequests();
    Http::fake([
        ISSUER.'/.well-known/openid-configuration' => Http::response([
            'issuer' => ISSUER,
            'authorization_endpoint' => ISSUER.'/authorize',
            'token_endpoint' => ISSUER.'/token',
            'jwks_uri' => ISSUER.'/keys',
        ]),
        ISSUER.'/keys' => Http::response(['keys' => [[
            'kty' => 'RSA', 'kid' => 'one', 'use' => 'sig', 'alg' => 'RS256', 'n' => encodeUrlSafe($rsa['n']), 'e' => encodeUrlSafe($rsa['e']),
        ]]]),
        ISSUER.'/token' => fn () => Http::response(['access_token' => 'access', 'id_token' => $idToken()]),
    ]);
}

function claims(array $changes = []): array
{
    return [
        'iss' => ISSUER, 'aud' => 'monitor', 'sub' => 'person-1', 'nonce' => session('oidc_nonce'), 'iat' => time(), 'exp' => time() + 300,
        'email' => 'anna@example.com', 'email_verified' => true, ...$changes,
    ];
}

function signInWith(array $changes = [], ?callable $sign = null): TestResponse
{
    $token = null;
    provider(function () use (&$token) {
        return $token;
    });
    parse_str(parse_url(test()->get('/auth/oidc/redirect')->assertRedirect()->headers->get('Location'), PHP_URL_QUERY), $query);
    $sign ??= fn (array $claims) => JWT::encode($claims, signingKey(), 'RS256', 'one');
    $token = $sign(claims($changes));

    return test()->get('/auth/oidc/callback?'.http_build_query(['code' => 'code', 'state' => $query['state']]));
}

beforeEach(function () {
    config(['services.oidc' => [
        'issuer' => ISSUER, 'client_id' => 'monitor', 'client_secret' => 'secret', 'label' => 'Company', 'scopes' => ['openid', 'email', 'profile'],
    ]]);
    $this->user = User::factory()->create(['email' => 'anna@example.com']);
    Membership::query()->create(['workspace_id' => Workspace::factory()->create()->id, 'user_id' => $this->user->id, 'role' => MemberRole::Member]);
});

it('is hidden without configuration', function () {
    config(['services.oidc.issuer' => '']);

    $this->getJson('/api/v1/session')->assertJsonPath('oidc.enabled', false);
    $this->get('/auth/oidc/redirect')->assertNotFound();
    $this->get('/auth/oidc/callback')->assertNotFound();
});

it('redirects with state, nonce and a code challenge', function () {
    provider(fn () => '');
    $location = $this->get('/auth/oidc/redirect')->assertRedirect()->headers->get('Location');
    parse_str(parse_url($location, PHP_URL_QUERY), $query);

    expect($location)->toStartWith(ISSUER.'/authorize?')
        ->and($query)->toMatchArray(['client_id' => 'monitor', 'response_type' => 'code', 'scope' => 'openid email profile', 'code_challenge_method' => 'S256'])
        ->and($query['state'])->not->toBeEmpty()
        ->and($query['nonce'])->not->toBeEmpty()
        ->and($query['code_challenge'])->not->toBeEmpty();
});

it('signs in a member and links the identity', function () {
    signInWith()->assertRedirect('/');
    $this->assertAuthenticatedAs($this->user);

    expect($this->user->refresh())->oidc_issuer->toBe(ISSUER)->oidc_subject->toBe('person-1');
    Http::assertSent(fn (Request $request) => $request->url() === ISSUER.'/token'
        && $request['code_verifier'] !== '' && $request->hasHeader('Authorization') && ! isset($request['client_secret']));
});

it('accepts an invited member', function () {
    $this->user->forceFill(['invited_at' => now()])->save();

    signInWith()->assertRedirect('/');
    expect($this->user->refresh()->isPending())->toBeFalse();
});

it('never links an account whose address nobody confirmed', function () {
    $this->user->forceFill(['email_verified_at' => null])->save();

    signInWith()->assertRedirect('/login?error=oidc_unverified_account');
    $this->assertGuest();
    expect($this->user->refresh()->oidc_subject)->toBeNull();
});

it('keeps an account that is linked already', function () {
    $this->user->forceFill(['email_verified_at' => null, 'oidc_issuer' => ISSUER, 'oidc_subject' => 'person-1'])->save();

    signInWith()->assertRedirect('/');
    $this->assertAuthenticatedAs($this->user);
});

it('confirms the address of an invited member and opens every invitation', function () {
    $this->user->forceFill(['invited_at' => now(), 'email_verified_at' => null])->save();
    Membership::query()->update(['invited_at' => now()]);

    signInWith()->assertRedirect('/');
    expect($this->user->refresh()->email_verified_at)->not->toBeNull()->and($this->user->activeMemberships()->count())->toBe(1);
});

it('lets a person with an account sign in to an open invitation', function () {
    Membership::query()->update(['invited_at' => now()]);

    signInWith()->assertRedirect('/');
    expect($this->user->activeMemberships()->count())->toBe(0);
});

it('returns to a page of this server only', function (string $next, string $expected) {
    provider(fn () => '');
    $this->get('/auth/oidc/redirect?'.http_build_query(['next' => $next]));

    expect(session('url.intended'))->toBe($expected === '' ? null : $expected);
})->with([
    ['/invitations/3?expires=1&signature=a', '/invitations/3?expires=1&signature=a'],
    ['//evil.example.com', ''],
    ['/\\evil.example.com', ''],
    ['https://evil.example.com', ''],
]);

it('refuses an identity it cannot trust', function (array $changes, string $error, string $reason) {
    Log::spy();
    signInWith($changes)->assertRedirect("/login?error={$error}");
    $this->assertGuest();
    Log::shouldHaveReceived('warning')->once()->with('OpenID Connect sign in failed', ['reason' => $reason]);
})->with([
    'unverified email' => [['email_verified' => false], 'oidc_unverified_email', 'The identity has no verified email'],
    'unknown person' => [['email' => 'eve@example.com'], 'oidc_unknown_member', 'No member matches the identity'],
    'wrong issuer' => [['iss' => 'https://evil.example.com'], 'oidc_failed', 'The identity token has a wrong issuer'],
    'wrong audience' => [['aud' => 'other'], 'oidc_failed', 'The identity token has a wrong audience'],
    'foreign authorized party' => [['aud' => ['monitor', 'other'], 'azp' => 'other'], 'oidc_failed', 'The identity token has a wrong authorized party'],
    'wrong nonce' => [['nonce' => 'other'], 'oidc_failed', 'The identity token has a wrong nonce'],
    'expired token' => [['exp' => 1000], 'oidc_failed', 'The identity token could not be verified'],
]);

it('refuses a token with a forged signature', function (callable $sign, string $reason) {
    Log::spy();
    signInWith([], $sign)->assertRedirect('/login?error=oidc_failed');
    $this->assertGuest();
    Log::shouldHaveReceived('warning')->once()->with('OpenID Connect sign in failed', ['reason' => $reason]);
})->with([
    'shared secret' => [fn (array $claims) => JWT::encode($claims, str_repeat('secret', 10), 'HS256', 'one'), 'The identity token could not be verified'],
    'unknown key' => [fn (array $claims) => JWT::encode($claims, signingKey(), 'RS256', 'two'), 'The identity token uses an unknown key'],
    'changed claims' => [function (array $claims) {
        [$header, , $signature] = explode('.', JWT::encode($claims, signingKey(), 'RS256', 'one'));

        return $header.'.'.encodeUrlSafe(json_encode([...$claims, 'sub' => 'other'])).'.'.$signature;
    }, 'The identity token could not be verified'],
    'no signature' => [fn (array $claims) => encodeUrlSafe('{"alg":"none","kid":"one"}').'.'.encodeUrlSafe(json_encode($claims)).'.', 'The identity token could not be verified'],
]);

it('refuses a wrong state', function () {
    provider(fn () => '');
    $this->get('/auth/oidc/redirect');

    $this->get('/auth/oidc/callback?code=code&state=wrong')->assertRedirect('/login?error=oidc_failed');
});

it('refuses a second identity with the same email', function () {
    $this->user->forceFill(['oidc_issuer' => ISSUER, 'oidc_subject' => 'person-0'])->save();

    signInWith()->assertRedirect('/login?error=oidc_unknown_member');
});

it('refuses a person without a workspace', function () {
    Membership::query()->delete();

    signInWith()->assertRedirect('/login?error=oidc_unknown_member');
});

it('keeps people out whom the directory disabled', function () {
    $this->user->forceFill(['source' => 'directory', 'directory_disabled_at' => now(), 'oidc_issuer' => ISSUER, 'oidc_subject' => 'person-1'])->save();

    signInWith()->assertRedirect('/login?error=oidc_unknown_member');
    $this->assertGuest();
});

it('links an unconfirmed account that no password opens', function () {
    $this->user->forceFill(['source' => 'sso', 'email_verified_at' => null])->save();

    signInWith()->assertRedirect('/');
    expect($this->user->refresh())->oidc_subject->toBe('person-1')->email_verified_at->not->toBeNull();
});

it('is closed while it is turned off', function () {
    config(['services.oidc.enabled' => false]);

    $this->get('/auth/oidc/redirect')->assertNotFound();
    $this->get('/auth/oidc/callback?code=a&state=b')->assertNotFound();
    $this->getJson('/api/v1/session')->assertJsonPath('oidc.enabled', false);
});
