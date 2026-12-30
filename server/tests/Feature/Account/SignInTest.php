<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Account\Notifications\ResetPasswordNotification;
use Illuminate\Support\Facades\Notification;
use PragmaRX\Google2FA\Google2FA;

const PASSWORD = 'a-long-password';

function person(array $attributes = []): User
{
    return User::factory()->create(['email' => 'anna@example.com', 'password' => PASSWORD, ...$attributes])->refresh();
}

it('signs in with the right password only', function () {
    $user = person();

    $this->postJson('/login', ['email' => 'anna@example.com', 'password' => 'wrong'])->assertUnprocessable();
    $this->assertGuest();

    $this->postJson('/login', ['email' => 'Anna@Example.com', 'password' => PASSWORD])
        ->assertOk()
        ->assertExactJson(['two_factor' => false]);
    $this->assertAuthenticatedAs($user);

    $this->postJson('/logout')->assertNoContent();
    $this->assertGuest();
});

it('limits the attempts to sign in', function () {
    person();

    for ($attempt = 0; $attempt < 5; $attempt++) {
        $this->postJson('/login', ['email' => 'anna@example.com', 'password' => 'wrong'])->assertUnprocessable();
    }

    $this->postJson('/login', ['email' => 'anna@example.com', 'password' => PASSWORD])->assertTooManyRequests();
});

it('has no public registration', function () {
    $this->postJson('/register', ['name' => 'Eve', 'email' => 'eve@example.com', 'password' => PASSWORD, 'password_confirmation' => PASSWORD])
        ->assertStatus(405);

    expect(User::query()->count())->toBe(0);
});

it('asks for the second factor after it is confirmed', function () {
    $user = person();
    $this->actingAs($user);

    $this->postJson('/user/two-factor-authentication')->assertStatus(423);
    $this->postJson('/user/confirm-password', ['password' => PASSWORD])->assertCreated();
    $this->postJson('/user/two-factor-authentication')->assertOk();
    $this->getJson('/user/two-factor-qr-code')->assertOk()->assertJsonStructure(['svg', 'url']);

    $secret = decrypt($user->refresh()->two_factor_secret);
    $this->postJson('/user/confirmed-two-factor-authentication', ['code' => app(Google2FA::class)->getCurrentOtp($secret)])->assertOk();
    $this->getJson('/api/v1/session')->assertJsonPath('user.twoFactorEnabled', true);
    $recoveryCode = $this->getJson('/user/two-factor-recovery-codes')->assertOk()->json(0);

    $this->postJson('/logout')->assertNoContent();
    $this->postJson('/login', ['email' => 'anna@example.com', 'password' => PASSWORD])->assertExactJson(['two_factor' => true]);
    $this->assertGuest();
    $this->postJson('/two-factor-challenge', ['code' => '000000'])->assertUnprocessable();
    $this->postJson('/two-factor-challenge', ['recovery_code' => $recoveryCode])->assertNoContent();
    $this->assertAuthenticatedAs($user);
});

it('sends a reset link without revealing who has an account', function () {
    Notification::fake();
    $user = person();

    $known = $this->postJson('/forgot-password', ['email' => 'anna@example.com'])->assertOk()->json();
    $unknown = $this->postJson('/forgot-password', ['email' => 'nobody@example.com'])->assertOk()->json();
    expect($unknown)->toBe($known);

    Notification::assertSentTo($user, ResetPasswordNotification::class, function (ResetPasswordNotification $notification) use ($user) {
        expect($notification->toMail($user)->actionUrl)
            ->toBe(url('/reset-password/'.$notification->token).'?email=anna%40example.com');

        $this->postJson('/reset-password', [
            'token' => $notification->token,
            'email' => $user->email,
            'password' => 'another-password',
            'password_confirmation' => 'another-password',
        ])->assertOk();

        return true;
    });

    $this->postJson('/login', ['email' => 'anna@example.com', 'password' => 'another-password'])->assertOk();
});

it('changes the profile and asks for the password when the email changes', function () {
    $this->actingAs($user = person());

    $this->putJson('/user/profile-information', ['name' => 'Anna B', 'email' => 'anna@example.com', 'locale' => 'sk'])->assertOk();
    $this->getJson('/api/v1/session')->assertJsonPath('user.locale', 'sk')->assertJsonPath('user.name', 'Anna B');

    $this->putJson('/user/profile-information', ['name' => 'Anna', 'email' => 'new@example.com'])->assertJsonValidationErrorFor('current_password');
    $this->putJson('/user/profile-information', ['name' => 'Anna', 'email' => 'new@example.com', 'current_password' => PASSWORD])->assertOk();

    expect($user->refresh()->email)->toBe('new@example.com');
});

it('changes the password only with the current one', function () {
    $this->actingAs(person());
    $input = ['password' => 'another-password', 'password_confirmation' => 'another-password'];

    $this->putJson('/user/password', [...$input, 'current_password' => 'wrong'])->assertJsonValidationErrorFor('current_password');
    $this->putJson('/user/password', [...$input, 'current_password' => PASSWORD])->assertOk();
});
