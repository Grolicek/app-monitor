<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Account\Notifications\PasswordChangedNotification;
use App\Modules\Account\Notifications\PasswordElsewhereNotification;
use App\Modules\Account\Notifications\ResetPasswordNotification;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;

beforeEach(function () {
    Notification::fake();
    config([
        'monitor.product.name' => 'Watch', 'monitor.directory.label' => 'Acme', 'services.oidc.label' => 'Company',
        'services.oidc.issuer' => 'https://id.example.com', 'mail.default' => 'smtp', 'mail.mailers.smtp.host' => 'mail.example.com',
    ]);
    $this->letterFor = function (array $account): PasswordElsewhereNotification {
        $user = User::factory()->create(['email' => 'nina@example.com']);
        $user->forceFill($account)->save();
        $this->postJson('/forgot-password', ['email' => 'nina@example.com'])->assertOk();
        $this->user = $user;

        return Notification::sent($user, PasswordElsewhereNotification::class)->sole();
    };
});

it('sends people of the directory to the page for a new password', function () {
    config(['monitor.directory.password_url' => 'https://password.example.com']);
    $message = ($this->letterFor)(['source' => 'directory'])->toMail($this->user);

    expect($message->subject)->toBe('Change your password in Acme')->and($message->actionUrl)->toBe('https://password.example.com');
    $this->getJson('/api/v1/session')->assertJsonPath('signIn.directory.passwordUrl', 'https://password.example.com');
});

it('names the people to ask when there is no such page', function () {
    $message = ($this->letterFor)(['source' => 'sso'])->toMail($this->user);

    expect($message->actionUrl)->toBeNull()->and($message->introLines)->toContain('Ask the people who look after Company for a new password. It then works here as well.');
});

it('knows the page of a common provider', function (string $issuer, string $page) {
    config(['services.oidc.issuer' => $issuer]);

    expect(($this->letterFor)(['source' => 'sso'])->toMail($this->user)->actionUrl)->toBe($page);
})->with([
    ['https://login.microsoftonline.com/tenant/v2.0', 'https://passwordreset.microsoftonline.com'],
    ['https://accounts.google.com', 'https://accounts.google.com/signin/recovery'],
]);

it('answers an invited person and one whose password is turned off', function (array $account, array $settings, string $subject) {
    config($settings);

    expect(($this->letterFor)($account)->toMail($this->user)->subject)->toBe($subject);
})->with([
    [fn () => ['invited_at' => now()], [], 'Your invitation is still open'],
    [[], ['monitor.security.allows_password_sign_in' => false], 'Passwords are turned off in Watch'],
]);

it('writes in the language of the person and shows no formatting of a name', function () {
    config(['services.oidc.label' => '<b>[x](https://evil.example.com)</b>']);
    $notification = ($this->letterFor)(['source' => 'sso', 'locale' => 'sk']);

    expect($this->user->preferredLocale())->toBe('sk')
        ->and((string) $notification->toMail($this->user)->render())->not->toContain('evil.example.com')->not->toContain('<b>');
});

it('tells about a changed password', function () {
    $user = User::factory()->create(['email' => 'nina@example.com']);
    $this->postJson('/reset-password', [
        'token' => Password::broker()->createToken($user), 'email' => 'nina@example.com',
        'password' => 'another-password', 'password_confirmation' => 'another-password',
    ])->assertOk();

    Notification::assertSentTo($user, PasswordChangedNotification::class);
    Notification::assertNotSentTo($user, ResetPasswordNotification::class);
});
