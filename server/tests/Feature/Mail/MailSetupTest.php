<?php

declare(strict_types=1);

use App\Core\Data\ProblemMessage;
use App\Core\Enums\NotificationReason;
use App\Modules\Account\Support\MailDelivery;
use App\Modules\Problems\Channels\DeliveryFailed;
use App\Modules\Problems\Channels\MailChannel;
use App\Modules\SelfCheck\SchedulerPulse;
use App\Modules\SelfCheck\SelfCheck;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Mail\TestCertificate;

require_once __DIR__.'/helpers.php';

beforeEach(function (): void {
    Http::preventStrayRequests();
    useGraph();
});

it('counts as set up only with every value', function (array $settings, bool $expected): void {
    useGraph($settings);

    expect(MailDelivery::isConfigured())->toBe($expected);
})->with([
    'secret' => [[], true],
    'certificate' => [['client_secret' => null, 'certificate' => '/run/secrets/mail.pem'], true],
    'no credential' => [['client_secret' => ''], false],
    'no tenant' => [['tenant' => null], false],
    'no client' => [['client_id' => ' '], false],
    'no mailbox' => [['mailbox' => null], false],
]);

it('tells the reason to the people of the channel in their language', function (): void {
    fakeGraph(fn () => Http::response(['error' => ['code' => 'ErrorAccessDenied']], 403));
    app()->setLocale('sk');
    $message = new ProblemMessage(reason: NotificationReason::Test, title: 'Test', summary: 'Test', locale: 'sk');

    expect(fn () => app(MailChannel::class)->send(['addresses' => ['ann@example.com']], $message))
        ->toThrow(DeliveryFailed::class, 'Aplikácia nesmie odosielať z tejto schránky.');
});

it('warns three weeks before the certificate ends', function (): void {
    $this->freezeSecond();
    $made = TestCertificate::create(days: 30);
    useGraph(['certificate' => base64_encode($made->certificate.$made->key)]);
    $findings = function (): array {
        app(SchedulerPulse::class)->beat();

        return app(SelfCheck::class)->ofInstallation();
    };

    expect($findings())->toBe([]);
    $this->getJson('/healthz')->assertOk()->assertJsonPath('checks.mail:certificate.0.status', 'pass');

    $this->travel(10)->days();
    expect($findings()[0]->key)->toBe('mail_certificate')
        ->and($findings()[0]->since?->isSameDay(now()->addDays(20)))->toBeTrue();
    $this->getJson('/healthz')->assertOk()->assertJsonPath('status', 'warn')->assertJsonPath('checks.mail:certificate.0.status', 'warn');

    useGraph(['certificate' => '/nowhere.pem']);
    expect($findings()[0]->since)->toBeNull();

    config(['mail.default' => 'log']);
    expect($findings())->toBe([]);
});

it('sends a test message from the terminal', function (): void {
    fakeGraph();

    $this->artisan('monitor:mail', ['address' => 'ann@example.com'])->expectsOutputToContain('accepted the message')->assertSuccessful();
    expect(lastRequest()['message']['toRecipients'][0]['emailAddress']['address'])->toBe('ann@example.com');
});

it('explains in the terminal why nothing was sent', function (array $config, array $arguments, string $text): void {
    config($config);
    Http::fake(['*' => Http::response(['error_codes' => [7000222]], 401)]);

    $this->artisan('monitor:mail', ['address' => 'ann@example.com', ...$arguments])->expectsOutputToContain($text)->assertFailed();
})->with([
    'refused' => [[], [], 'The client secret has expired.'],
    'unfinished' => [['mail.mailers.graph.tenant' => null], [], 'MAIL_GRAPH_TENANT'],
    'log' => [[], ['--mailer' => 'log'], 'sends nothing'],
    'unknown mailer' => [[], ['--mailer' => 'pigeon'], 'no mailer'],
    'wrong address' => [[], ['address' => 'ann'], 'not an email address'],
    'closed port' => [['mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1], ['--mailer' => 'smtp'], 'could not be reached'],
]);
