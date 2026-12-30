<?php

declare(strict_types=1);

use App\Core\Enums\MemberRole;
use App\Models\Membership;
use App\Models\User;

const SETUP = [
    'workspaceName' => 'Night Shift',
    'name' => 'Anna',
    'email' => 'Anna@Example.com',
    'password' => 'a-long-password',
    'password_confirmation' => 'a-long-password',
];

beforeEach(function () {
    config(['monitor.setup.code' => str_repeat('setup-code-', 4)]);
    $this->postJson('/api/v1/setup/code', ['code' => str_repeat('setup-code-', 4)])->assertNoContent();
});

it('creates the first owner once', function () {
    $this->getJson('/api/v1/session')->assertOk()->assertJson(['user' => null, 'workspaces' => [], 'setupRequired' => true]);

    $this->postJson('/api/v1/setup', SETUP)->assertNoContent();

    $this->getJson('/api/v1/session')
        ->assertJsonPath('setupRequired', false)
        ->assertJsonPath('user.email', 'anna@example.com')
        ->assertJsonPath('workspaces.0.slug', 'night-shift')
        ->assertJsonPath('workspaces.0.role', 'owner');

    $this->postJson('/api/v1/setup', [...SETUP, 'email' => 'eve@example.com'])->assertNotFound();
    expect(User::query()->count())->toBe(1);
});

it('rejects a weak password', function () {
    $this->postJson('/api/v1/setup', [...SETUP, 'password' => 'short', 'password_confirmation' => 'short'])
        ->assertJsonValidationErrorFor('password');
});

it('never uses a reserved word as the address of a workspace', function () {
    $this->postJson('/api/v1/setup', [...SETUP, 'workspaceName' => 'Login'])->assertNoContent();
    $this->getJson('/api/v1/session')->assertJsonPath('workspaces.0.slug', 'login-2');
});

it('installs from the command line', function () {
    $this->artisan('monitor:install', [
        '--workspace' => 'Office', '--name' => 'Anna', '--email' => 'anna@example.com', '--password' => 'a-long-password',
    ])->assertSuccessful();

    expect(Membership::query()->sole()->role)->toBe(MemberRole::Owner);

    $this->artisan('monitor:install', [
        '--workspace' => 'Office', '--name' => 'Eve', '--email' => 'eve@example.com', '--password' => 'a-long-password',
    ])->assertFailed();
});

it('keeps the language in which the first person set the server up', function () {
    $this->postJson('/api/v1/setup', SETUP, ['Accept-Language' => 'sk'])->assertNoContent();

    expect(User::query()->sole()->locale)->toBe('sk');
});
