<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Account\Notifications\ConfirmEmailNotification;
use App\Modules\Account\Notifications\EmailChangedNotification;
use App\Modules\Account\Notifications\EmailChangeRequestedNotification;
use App\Modules\Account\Notifications\PasswordChangedNotification;
use App\Modules\Account\Notifications\PasswordElsewhereNotification;
use App\Modules\Account\Support\PasswordPlace;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    config(['mail.default' => 'smtp']);
    Notification::fake();
    $this->user = User::factory()->create(['email' => 'anna@example.com', 'password' => 'a-long-password', 'locale' => 'sk'])->refresh();
    $this->actingAs($this->user);
});

function changeAddress(string $address): TestResponse
{
    return test()->putJson('/user/profile-information', ['name' => 'Anna', 'email' => $address, 'current_password' => 'a-long-password']);
}

/** @return array<string, list<string>> */
function mailedTo(string $notification): array
{
    $sent = [];
    Notification::assertSentOnDemand($notification, function (object $mail, array $channels, AnonymousNotifiable $receiver) use (&$sent): bool {
        $sent[$receiver->routes['mail']][] = $mail->url ?? $mail->newAddress;

        return true;
    });

    return $sent;
}

function confirmationPath(string $address): string
{
    $url = array_last(mailedTo(ConfirmEmailNotification::class)[$address]);
    expect($url)->toStartWith(config('app.url').'/confirm-email?');

    return '/api/v1/email-confirmation?'.parse_url($url, PHP_URL_QUERY);
}

it('uses a new address only after its owner confirmed it', function () {
    changeAddress('New@example.com')->assertOk();

    expect($this->user->refresh())->email->toBe('anna@example.com')->pending_email->toBe('new@example.com')->email_verified_at->not->toBeNull()
        ->and(mailedTo(EmailChangeRequestedNotification::class))->toBe(['anna@example.com' => ['new@example.com']]);
    $this->getJson('/api/v1/session')->assertJsonPath('user.email', 'anna@example.com')->assertJsonPath('user.pendingEmail', 'new@example.com');

    $path = confirmationPath('new@example.com');
    $this->postJson($path)->assertNoContent();

    expect($this->user->refresh())->email->toBe('new@example.com')->pending_email->toBeNull()->email_verified_at->not->toBeNull()
        ->and(mailedTo(EmailChangedNotification::class))->toBe(['anna@example.com' => ['new@example.com']]);
    $this->postJson($path)->assertStatus(410);
});

it('needs the signature and the account that asked', function () {
    changeAddress('new@example.com')->assertOk();
    $path = confirmationPath('new@example.com');

    $this->postJson(str_replace('address=', 'address=0', $path))->assertForbidden();
    $this->flushSession();
    $this->actingAs(User::factory()->create()->refresh())->postJson($path)->assertStatus(410);
    auth()->forgetGuards();
    $this->flushSession();
    $this->postJson($path)->assertUnauthorized();

    $this->travel(25)->hours();
    $this->actingAs($this->user)->postJson($path)->assertForbidden();
    expect($this->user->refresh()->email)->toBe('anna@example.com');
});

it('stops a change that was replaced, cancelled or answered with a new password', function (Closure $stop) {
    changeAddress('new@example.com')->assertOk();
    $path = confirmationPath('new@example.com');
    $stop();
    $this->flushSession();

    $this->actingAs($this->user->refresh())->postJson($path)->assertStatus(410);
    expect($this->user->refresh()->email)->toBe('anna@example.com');
})->with([
    'replaced' => [fn () => changeAddress('other@example.com')->assertOk()],
    'cancelled' => [fn () => test()->deleteJson('/api/v1/email-confirmation')->assertNoContent()],
    'new password' => [fn () => test()->putJson('/user/password', [
        'current_password' => 'a-long-password', 'password' => 'another-password', 'password_confirmation' => 'another-password',
    ])->assertOk()],
    'reset password' => [function () {
        auth()->logout();
        test()->postJson('/reset-password', [
            'token' => Password::createToken(test()->user), 'email' => 'anna@example.com',
            'password' => 'another-password', 'password_confirmation' => 'another-password',
        ])->assertOk();
    }],
]);

it('takes no address that got an account in the meantime', function () {
    changeAddress('new@example.com')->assertOk();
    $path = confirmationPath('new@example.com');
    User::factory()->create(['email' => 'new@example.com']);

    $this->postJson($path)->assertJsonValidationErrorFor('email');
    expect($this->user->refresh())->email->toBe('anna@example.com')->pending_email->toBeNull();
    changeAddress('NEW@example.com')->assertJsonValidationErrorFor('email');
});

it('changes no address while the server cannot send mail', function () {
    config(['mail.default' => 'log']);

    changeAddress('new@example.com')->assertJsonValidationErrorFor('email');
    expect($this->user->refresh()->pending_email)->toBeNull();
    $this->getJson('/api/v1/session')->assertJsonPath('mailEnabled', false);
    $this->putJson('/user/profile-information', ['name' => 'Anna B', 'email' => 'anna@example.com'])->assertOk();
});

it('confirms the present address of an account', function () {
    $this->postJson('/api/v1/email-confirmation/mail')->assertStatus(410);
    $this->user->forceFill(['email_verified_at' => null])->save();

    $this->postJson('/api/v1/email-confirmation/mail')->assertNoContent();
    $this->postJson(confirmationPath('anna@example.com'))->assertNoContent();
    $this->getJson('/api/v1/session')->assertJsonPath('user.isEmailConfirmed', true);
});

it('limits the mails of one person', function () {
    for ($attempt = 0; $attempt < 6; $attempt++) {
        changeAddress("new{$attempt}@example.com")->assertOk();
    }

    changeAddress('another@example.com')->assertTooManyRequests();
    expect($this->user->refresh()->pending_email)->toBe('new5@example.com');
});

it('confirms an address by a password from the mailbox', function () {
    $this->user->forceFill(['email_verified_at' => null])->save();
    auth()->logout();

    $this->postJson('/reset-password', [
        'token' => Password::createToken($this->user), 'email' => 'anna@example.com',
        'password' => 'another-password', 'password_confirmation' => 'another-password',
    ])->assertOk();

    expect($this->user->refresh()->email_verified_at)->not->toBeNull();
});

it('writes every mail in both languages', function (object $notification) {
    $english = $notification->toMail(new AnonymousNotifiable)->render();
    app()->setLocale('sk');
    $slovak = $notification->toMail(new AnonymousNotifiable)->render();

    expect($slovak)->not->toBe($english)->toContain('Túto správu poslal')->toContain('lang="sk"');
})->with([
    [fn () => new ConfirmEmailNotification('https://monitor.example.com/confirm-email')],
    [fn () => new EmailChangeRequestedNotification('new@example.com')],
    [fn () => new EmailChangedNotification('new@example.com')],
    [fn () => new PasswordChangedNotification],
    [fn () => new PasswordElsewhereNotification(null)],
    [fn () => new PasswordElsewhereNotification(PasswordPlace::provider())],
    [fn () => new PasswordElsewhereNotification(null, isInvited: true)],
]);
