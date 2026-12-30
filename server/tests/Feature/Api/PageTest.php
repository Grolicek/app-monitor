<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Foundation\Vite;

beforeEach(function () {
    $this->withoutVite();
});

it('answers pages with the application', function (string $path) {
    $this->get($path)->assertOk()->assertSee('id="app"', false);
})->with(['/', '/login', '/setup', '/office/problems/5', '/reset-password/abc', '/invitations/4', '/apiary', '/exports']);

it('keeps the paths of machines free', function (string $path) {
    $this->get($path)->assertNotFound();
})->with(['/api', '/api/unknown', '/auth/unknown', '/export/unknown', '/user/unknown', '/build/missing.js']);

it('sends secure headers with a fresh nonce', function () {
    $policy = fn (): string => $this->get('/login')->headers->get('Content-Security-Policy');
    $first = $policy();
    preg_match("/script-src 'self' 'nonce-([^']+)'/", $first, $match);

    expect($match[1])->not->toBeEmpty()
        ->and($first)->toContain("frame-ancestors 'none'")->not->toContain('unsafe-eval')
        ->and($policy())->not->toBe($first);
    $this->get('/login')->assertSee($this->app->make(Vite::class)->cspNonce())
        ->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeaderMissing('Strict-Transport-Security');
    $this->get('https://localhost/login')->assertHeader('Strict-Transport-Security');
    $this->actingAs(User::factory()->create())->getJson('/api/v1/session')->assertHeader('Cache-Control', 'no-store, private');
});
