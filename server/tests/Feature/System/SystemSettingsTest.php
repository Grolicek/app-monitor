<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Models\SystemSetting;
use App\Modules\Account\Support\MailDelivery;
use App\Modules\System\Settings\SystemSettings;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Jobs\SyncJob;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Tests\Feature\Api\Office;

require_once __DIR__.'/helpers.php';

const SETTINGS = '/api/v1/system/settings';

/** Another process keeps its own copy of the configuration. */
function saveElsewhere(string $section, array $values): void
{
    DB::table('system_settings')->updateOrInsert(['section' => $section], ['values' => Crypt::encryptString(json_encode($values))]);
}

it('is closed to everybody but administrators', function (string $method, string $path): void {
    $this->json($method, "/api/v1/system/{$path}")->assertUnauthorized();
    $this->actingAs(Office::open()->user)->json($method, "/api/v1/system/{$path}")->assertForbidden();
})->with([
    ['GET', 'settings'], ['GET', 'settings/mail'], ['PUT', 'settings/mail'], ['DELETE', 'settings/mail'], ['POST', 'settings/mail/test'],
    ['GET', 'status'], ['GET', 'workspaces'], ['POST', 'workspaces'], ['POST', 'workspaces/1/join'], ['GET', 'audit'],
]);

it('lists every section and opens its values with their origin', function (): void {
    config(['monitor.retention.event_days' => 30]);
    $this->actingAs(administrator());

    $this->getJson(SETTINGS)->assertOk()->assertJsonPath('data.*.section', ['general', 'mail', 'directory', 'sso', 'security', 'data', 'alerting', 'updates'])
        ->assertJsonPath('data.0.isChanged', false)->assertJsonPath('data.0.updatedBy', null);
    $this->getJson(SETTINGS.'/data')->assertOk()
        ->assertJsonPath('data.values', ['eventDays' => 30, 'metricDays' => 395, 'queueSampleDays' => 14, 'maximumMegabytes' => 25, 'requestsPerMinute' => 600])
        ->assertJsonPath('data.origins.eventDays', 'server')->assertJsonPath('data.origins.metricDays', 'default');
    $this->getJson(SETTINGS.'/unknown')->assertNotFound();
});

it('opens and saves every section with the values it shows', function (string $section): void {
    $this->actingAs(administrator());
    $values = $this->getJson(SETTINGS."/{$section}")->assertOk()->json('data.values');

    $this->putJson(SETTINGS."/{$section}", $values)->assertOk()->assertJsonPath('data.values', $values);
})->with(['general', 'mail', 'directory', 'sso', 'security', 'data', 'alerting', 'updates']);

it('uses a saved value at once and returns to the one of the server', function (): void {
    $user = administrator();
    $this->actingAs($user)->putJson(SETTINGS.'/data', ['eventDays' => 5, 'metricDays' => 90, 'queueSampleDays' => 3, 'maximumMegabytes' => 2, 'requestsPerMinute' => 50])
        ->assertOk()->assertJsonPath('data.origins.eventDays', 'interface')->assertJsonPath('data.updatedBy.name', $user->name);

    expect(config('monitor.retention.event_days'))->toBe(5)
        ->and(config('monitor.retention.hour_metric_days'))->toBe(90)
        ->and(config('monitor.ingest.maximum_bytes'))->toBe(2_000_000)
        ->and(config('monitor.ingest.requests_per_minute'))->toBe(50);

    $this->deleteJson(SETTINGS.'/data')->assertOk()->assertJsonPath('data.values.eventDays', 14)->assertJsonPath('data.updatedAt', null);
    expect(config('monitor.retention.event_days'))->toBe(14)->and(config('monitor.ingest.maximum_bytes'))->toBe(25_000_000);
});

it('never returns, stores openly or records a secret', function (): void {
    $this->actingAs(administrator());
    $answers = [
        $this->putJson(SETTINGS.'/mail', smtpSettings())->assertOk()->assertJsonPath('data.values.password', null)->assertJsonPath('data.secrets.password', true),
        $this->getJson(SETTINGS.'/mail')->assertOk(),
        $this->putJson(SETTINGS.'/directory', directorySettings())->assertOk(),
        $this->getJson('/api/v1/system/audit')->assertOk(),
        $this->deleteJson(SETTINGS.'/directory')->assertOk(),
    ];

    foreach ($answers as $answer) {
        expect($answer->getContent())->not->toContain('mail-secret-1')->not->toContain('bind-secret-1');
    }

    expect(DB::table('system_settings')->value('values'))->not->toContain('smtp.example.com')
        ->and(AuditEntry::query()->get()->toJson())->not->toContain('-secret-1');
});

it('keeps a secret only while its address stays', function (string $section, array $settings, string $secret, array $harmless, array $elsewhere): void {
    $this->actingAs(administrator())->putJson(SETTINGS."/{$section}", $settings)->assertOk();

    $this->putJson(SETTINGS."/{$section}", [...$settings, ...$harmless, $secret => null])->assertOk();
    expect(app(SystemSettings::class)->values($section)[$secret])->toBe($settings[$secret]);

    foreach ($elsewhere as $change) {
        $this->putJson(SETTINGS."/{$section}", [...$settings, ...$change, $secret => null])->assertUnprocessable()->assertJsonValidationErrors($secret);
        $this->postJson(SETTINGS."/{$section}/test", ['values' => [...$settings, ...$change, $secret => null], 'input' => ['to' => 'ann@example.com']])
            ->assertOk()->assertJsonPath('data.isOk', false);
    }
})->with([
    'mail' => fn (): array => ['mail', smtpSettings(), 'password', ['fromName' => 'Other'], [['host' => 'evil.example.com'], ['port' => 2525], ['encryption' => 'none']]],
    'directory' => fn (): array => ['directory', directorySettings(), 'bindPassword', ['label' => 'Other'], [['hosts' => ['evil.example.com']], ['port' => 389], ['verifiesCertificate' => false]]],
    'sso' => fn (): array => ['sso', ['isEnabled' => true, 'label' => 'Company', 'issuer' => 'https://id.example.com', 'clientId' => 'monitor', 'clientSecret' => 'oidc-secret', 'scopes' => 'openid email'], 'clientSecret', ['label' => 'Other'], [['issuer' => 'https://evil.example.com']]],
]);

it('guards a secret of the server in the same way and leaves it there', function (): void {
    config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => 'smtp.example.com', 'mail.mailers.smtp.port' => 587, 'mail.mailers.smtp.password' => 'from-server']);
    $this->actingAs(administrator());

    $this->putJson(SETTINGS.'/mail', smtpSettings(['password' => null, 'host' => 'evil.example.com']))->assertUnprocessable()->assertJsonValidationErrors('password');
    $this->putJson(SETTINGS.'/mail', smtpSettings(['password' => null]))->assertOk()->assertJsonPath('data.origins.password', 'server')->assertJsonPath('data.secrets.password', true);

    expect(SystemSetting::query()->sole()->values)->not->toHaveKey('password')
        ->and(config('mail.mailers.smtp.password'))->toBe('from-server');
});

it('does not ask for the secret of another way of sending', function (): void {
    $this->actingAs(administrator())->putJson(SETTINGS.'/mail', smtpSettings(['clientSecret' => 'graph-secret', 'tenant' => 'example.com']))->assertOk();

    $this->putJson(SETTINGS.'/mail', smtpSettings(['host' => 'new.example.com', 'password' => 'new-password', 'clientSecret' => null, 'tenant' => 'example.com']))->assertOk();
    expect(app(SystemSettings::class)->values('mail')['clientSecret'])->toBe('graph-secret');
});

it('asks only for what the chosen way needs', function (string $section, array $values, array $missing): void {
    $this->actingAs(administrator())->putJson(SETTINGS."/{$section}", $values)->assertUnprocessable()->assertOnlyJsonValidationErrors($missing);
})->with([
    'smtp' => ['mail', ['driver' => 'smtp'], ['fromAddress', 'host', 'port', 'encryption']],
    'graph with a secret' => ['mail', ['driver' => 'graph', 'authentication' => 'secret'], ['fromAddress', 'tenant', 'clientId', 'clientSecret']],
    'graph with a certificate' => ['mail', ['driver' => 'graph', 'authentication' => 'certificate'], ['fromAddress', 'tenant', 'clientId', 'certificate']],
    'directory' => ['directory', ['isEnabled' => true, 'createsAccounts' => true], ['label', 'hosts', 'port', 'encryption', 'baseDn', 'usernameAttribute', 'nameAttribute', 'emailAttribute', 'idAttribute', 'workspaceId']],
    'sso' => ['sso', ['isEnabled' => true], ['label', 'issuer', 'clientId', 'clientSecret']],
    'security' => ['security', ['allowsPasswordSignIn' => true, 'requiresTwoFactor' => 'some', 'sessionMinutes' => 1, 'allowsPrivateNetworks' => true], ['requiresTwoFactor', 'sessionMinutes']],
]);

it('accepts no file path as a certificate', function (): void {
    $this->actingAs(administrator())->putJson(SETTINGS.'/mail', ['driver' => 'graph', 'fromAddress' => 'a@example.com', 'tenant' => 't', 'clientId' => 'c', 'authentication' => 'certificate', 'certificate' => '/etc/passwd', 'certificateKey' => '/etc/shadow'])
        ->assertUnprocessable()->assertOnlyJsonValidationErrors(['certificate', 'certificateKey']);
});

it('builds the mailer from the saved values', function (string $encryption, bool $isTls, bool $mayUpgrade, bool $mustUpgrade): void {
    expect(MailDelivery::isConfigured())->toBeFalse();
    Mail::mailer('smtp');
    $this->actingAs(administrator())->putJson(SETTINGS.'/mail', smtpSettings(['encryption' => $encryption]))->assertOk();
    $transport = Mail::mailer()->getSymfonyTransport();

    expect(MailDelivery::isConfigured())->toBeTrue()
        ->and($transport)->toBeInstanceOf(EsmtpTransport::class)
        ->and($transport->getStream()->getHost())->toBe('smtp.example.com')
        ->and($transport->getStream()->isTLS())->toBe($isTls)
        ->and($transport->isAutoTls())->toBe($mayUpgrade)
        ->and($transport->isTlsRequired())->toBe($mustUpgrade)
        ->and($transport->getPassword())->toBe('mail-secret-1');
})->with([['none', false, false, false], ['starttls', false, true, true], ['tls', true, true, false]]);

it('reaches a running worker before its next job', function (): void {
    $job = fn () => Event::dispatch(new JobProcessing('database', new SyncJob(app(), '{}', 'database', 'default')));
    $job();
    $before = Mail::mailer('smtp');
    saveElsewhere('mail', smtpSettings());
    saveElsewhere('general', ['name' => 'Watchtower', 'url' => 'https://watch.example.com', 'locale' => 'sk', 'timezone' => 'Europe/Bratislava']);
    $job();

    expect(Mail::mailer('smtp'))->not->toBe($before)
        ->and(config('mail.default'))->toBe('smtp')
        ->and(app()->getLocale())->toBe('sk')
        ->and(url('/login'))->toBe('https://watch.example.com/login');

    DB::table('system_settings')->delete();
    $job();
    expect(config('mail.default'))->toBe('array')->and(config('monitor.product.name'))->toBe(config('monitor.defaults.name'));
});

it('costs one query for a request and decrypts only after a change', function (): void {
    saveElsewhere('data', ['eventDays' => 3]);
    DB::enableQueryLog();
    app(SystemSettings::class)->refresh();
    app(SystemSettings::class)->refresh();

    expect(DB::getQueryLog())->toHaveCount(2)->and(config('monitor.retention.event_days'))->toBe(3)->and(config('monitor.retention.hour_metric_days'))->toBe(395);
    $this->flushSession();
    DB::flushQueryLog();
    $this->getJson('/readyz')->assertOk();
    expect(collect(DB::getQueryLog())->pluck('query')->filter(fn (string $query): bool => str_contains($query, 'system_settings')))->toBeEmpty();
});

it('gives the name, the language and the session their saved values', function (): void {
    saveElsewhere('general', ['name' => 'Watchtower', 'url' => 'https://watch.example.com/', 'locale' => 'sk', 'timezone' => 'UTC']);
    saveElsewhere('security', ['allowsPasswordSignIn' => true, 'requiresTwoFactor' => 'nobody', 'sessionMinutes' => 7, 'allowsPrivateNetworks' => false]);
    $this->freezeSecond();

    $answer = $this->getJson('/api/v1/session')->assertOk()->assertJsonPath('product.name', 'Watchtower');
    $cookie = collect($answer->headers->getCookies())->first(fn ($cookie): bool => $cookie->getName() === config('session.cookie'));

    expect($cookie->getExpiresTime())->toBe(now()->addMinutes(7)->getTimestamp())
        ->and($cookie->isSecure())->toBeFalse()
        ->and(config('app.url'))->toBe('https://watch.example.com')
        ->and(config('mail.from.name'))->toBe('Watchtower')
        ->and(config('monitor.network.allow_private'))->toBeFalse();
    $this->getJson('/api/v1/system/status', ['Accept-Language' => ''])->assertUnauthorized()->assertJsonPath('message', __('errors.401', [], 'sk'));
});

it('marks the session cookie as secure on a secure request', function (): void {
    $answer = $this->getJson('https://localhost/api/v1/session')->assertOk();
    $cookie = collect($answer->headers->getCookies())->first(fn ($cookie): bool => $cookie->getName() === config('session.cookie'));

    expect($cookie->isSecure())->toBeTrue();
});

it('survives values it cannot read and lets the administrator replace them', function (): void {
    DB::table('system_settings')->insert(['section' => 'data', 'values' => 'broken']);
    saveElsewhere('gone', ['a' => 1]);
    $this->actingAs(administrator());

    $this->getJson(SETTINGS.'/data')->assertOk()->assertJsonPath('data.values.eventDays', 14)->assertJsonPath('data.origins.eventDays', 'default');
    expect(app(SystemSettings::class)->unreadable())->toBe(['data']);
    $this->deleteJson(SETTINGS.'/data')->assertOk();
    expect(app(SystemSettings::class)->unreadable())->toBe([]);
});

it('keeps working while the database is away', function (): void {
    saveElsewhere('data', ['eventDays' => 3]);
    app(SystemSettings::class)->refresh();
    config(['database.connections.away' => [...config('database.connections.pgsql'), 'database' => 'missing_database'], 'database.default' => 'away']);

    app(SystemSettings::class)->refresh();
    config(['database.default' => 'pgsql']);
    expect(config('monitor.retention.event_days'))->toBe(3);
});

it('tests mail with unsaved values and forgets them', function (): void {
    Http::fake(['login.microsoftonline.com/*' => Http::response(['access_token' => 'token', 'expires_in' => 3600]), 'graph.microsoft.com/*' => Http::response(null, 202)]);
    $this->actingAs(administrator());
    $values = ['driver' => 'graph', 'fromAddress' => 'monitor@example.com', 'tenant' => 'example.com', 'clientId' => 'client', 'authentication' => 'secret', 'clientSecret' => 'graph-secret'];

    $this->postJson(SETTINGS.'/mail/test', ['values' => $values, 'input' => ['to' => 'ann@example.com']])->assertOk()->assertJsonPath('data.isOk', true);
    Http::assertSent(fn ($request): bool => str_contains($request->url(), 'users/monitor%40example.com/sendMail'));
    expect(config('mail.default'))->toBe('array')->and(config('mail.mailers.graph.client_secret'))->toBeEmpty()->and(SystemSetting::query()->count())->toBe(0);

    $this->postJson(SETTINGS.'/mail/test', ['values' => $values, 'input' => []])->assertOk()->assertJsonPath('data.isOk', false);
    $this->postJson(SETTINGS.'/mail/test', ['values' => ['driver' => 'none'], 'input' => ['to' => 'ann@example.com']])->assertOk()->assertJsonPath('data.isOk', false);
    $this->postJson(SETTINGS.'/data/test', [])->assertNotFound();
});

it('explains a mail server that cannot be reached', function (): void {
    $this->actingAs(administrator())
        ->postJson(SETTINGS.'/mail/test', ['values' => smtpSettings(['host' => '127.0.0.1', 'port' => 1]), 'input' => ['to' => 'ann@example.com']])
        ->assertOk()->assertJsonPath('data', ['isOk' => false, 'message' => 'The mail server could not be reached.', 'details' => []]);
});

it('tests the discovery of an identity provider', function (): void {
    $issuer = 'https://id.example.com';
    Http::fake([
        "{$issuer}/.well-known/openid-configuration" => Http::sequence()
            ->push(['issuer' => $issuer, 'authorization_endpoint' => "{$issuer}/authorize", 'token_endpoint' => "{$issuer}/token", 'jwks_uri' => "{$issuer}/keys"])
            ->push(['issuer' => 'https://other.example.com'])
            ->push(null, 404),
        "{$issuer}/keys" => Http::response(['keys' => [['kid' => '1']]]),
    ]);
    $values = ['isEnabled' => true, 'label' => 'Company', 'issuer' => "{$issuer}/", 'clientId' => 'monitor', 'clientSecret' => 'oidc-secret', 'scopes' => 'openid'];
    $this->actingAs(administrator());
    $test = fn () => $this->postJson(SETTINGS.'/sso/test', ['values' => $values, 'input' => []])->assertOk();

    $test()->assertJsonPath('data.isOk', true)->assertJsonPath('data.details.0.value', "{$issuer}/authorize");
    $test()->assertJsonPath('data.isOk', false);
    expect($test()->assertJsonPath('data.isOk', false)->json('data.message'))->toContain('404');
});

it('names a field like the interface does', function (): void {
    $user = administrator();
    $user->forceFill(['locale' => 'sk'])->save();
    $this->actingAs($user)->putJson(SETTINGS.'/directory', directorySettings(['hosts' => ['ldap://x'], 'port' => null, 'bindPassword' => null]))
        ->assertUnprocessable()->assertJsonPath('errors.port.0', 'Vyplňte: Port')
        ->assertJsonFragment(['hosts.0' => ['Servery: hodnota má nesprávny tvar']]);
});
