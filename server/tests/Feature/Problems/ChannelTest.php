<?php

declare(strict_types=1);

namespace Tests\Feature\Problems;

use App\Core\Data\ProblemMessage;
use App\Core\Enums\NotificationReason;
use App\Core\Enums\ProblemKind;
use App\Core\Enums\Severity;
use App\Modules\Problems\Channels\DeliveryFailed;
use App\Modules\Problems\Channels\MailChannel;
use App\Modules\Problems\Channels\NextcloudTalkChannel;
use App\Modules\Problems\Channels\WebhookChannel;
use App\Modules\Problems\Notifications\MessageBuilder;
use App\Modules\Problems\Notifications\MessageCodec;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

require_once __DIR__.'/helpers.php';

beforeEach(function (): void {
    startOn();
    Http::preventStrayRequests();
});

function message(string $title = 'The queue default does not move', string $locale = 'en'): ProblemMessage
{
    return new ProblemMessage(
        reason: NotificationReason::Opened,
        title: $title,
        summary: 'It started at noon.',
        severity: Severity::Critical,
        url: 'https://monitor.test/acme/problems/1',
        facts: [['label' => 'Project', 'value' => 'Shop']],
        problemId: 1,
        place: ['project' => 'Shop', 'environment' => 'Production', 'isProduction' => true, 'service' => null],
        locale: $locale,
    );
}

it('signs a webhook over the timestamp and the body', function (): void {
    Http::fake(['hooks.example.com/*' => Http::response('', 204)]);
    $secret = str_repeat('s', 32);
    app(WebhookChannel::class)->send(['url' => 'https://hooks.example.com/in', 'secret' => $secret], message());

    Http::assertSent(function (Request $request) use ($secret): bool {
        $timestamp = $request->header('X-Monitor-Timestamp')[0];
        $expected = hash_hmac('sha256', $timestamp.'.'.$request->body(), $secret);

        return $timestamp === (string) now()->getTimestamp()
            && hash_equals($expected, $request->header('X-Monitor-Signature')[0])
            && $request['event'] === 'opened'
            && $request['problem']['id'] === 1
            && $request['place']['environment'] === 'Production'
            && ! str_contains($request->body(), $secret);
    });
});

it('signs a Talk message over the random value and the text', function (): void {
    Http::fake(['cloud.example.com/*' => Http::response('', 201)]);
    $secret = str_repeat('s', 40);
    $config = ['baseUrl' => 'https://cloud.example.com/', 'roomToken' => 'abc123', 'botSecret' => $secret];
    app(NextcloudTalkChannel::class)->send($config, message('**Hi** @all [x](http://evil.test)'));

    Http::assertSent(function (Request $request) use ($secret): bool {
        $random = $request->header('X-Nextcloud-Talk-Bot-Random')[0];
        $expected = hash_hmac('sha256', $random.$request['message'], $secret);

        return $request->url() === 'https://cloud.example.com/ocs/v2.php/apps/spreed/api/v1/bot/abc123/message'
            && $request->hasHeader('OCS-APIRequest', 'true')
            && strlen($random) === 64
            && $request->header('X-Nextcloud-Talk-Bot-Signature')[0] === $expected
            && ! str_contains($request['message'], '@all')
            && ! str_contains($request['message'], '[x](http');
    });
});

it('names a refusal without the address or the secret', function (): void {
    Http::fake(['*' => Http::response('secret answer', 500)]);

    app(WebhookChannel::class)->send(['url' => 'https://hooks.example.com/private-path', 'secret' => 'x'], message());
})->throws(DeliveryFailed::class, 'The receiver answered with status 500.');

it('refuses a webhook to a metadata address', function (): void {
    Http::fake();

    expect(fn () => app(WebhookChannel::class)->send(['url' => 'http://169.254.169.254/latest', 'secret' => 'x'], message()))
        ->toThrow(DeliveryFailed::class);
    Http::assertNothingSent();
});

it('mails html and text to every address', function (): void {
    app(MailChannel::class)->send(['addresses' => ['a@example.com', 'b@example.com']], message("Bad <script>title</script>\r\nBcc: x@example.com"));

    $sent = Mail::mailer()->getSymfonyTransport()->messages()->sole()->getOriginalMessage();
    expect($sent->getTo())->toHaveCount(2)
        ->and($sent->getBcc())->toBe([])
        ->and($sent->getSubject())->toStartWith('New problem: Bad')->toEndWith('(Shop, Production)')
        ->and($sent->getHtmlBody())->toContain('&lt;script&gt;')->not->toContain('<script>')
        ->and($sent->getHtmlBody())->toContain('prefers-color-scheme: dark')
        ->and($sent->getTextBody())->toContain('Project: Shop')->toContain('https://monitor.test/acme/problems/1');
});

it('writes the mail in the language and timezone of the workspace', function (): void {
    $environment = environment(workspace: ['locale' => 'sk', 'timezone' => 'Europe/Bratislava', 'slug' => 'acme']);
    $problem = record($environment, report(ProblemKind::Exception, Severity::Critical, occurrences: 3));
    minutesPass(95);
    $message = app(MessageBuilder::class)->forProblem($problem, NotificationReason::Reminder);
    app(MailChannel::class)->send(['addresses' => ['a@example.com']], $message);

    $sent = Mail::mailer()->getSymfonyTransport()->messages()->sole()->getOriginalMessage();
    expect($sent->getSubject())->toStartWith('Stále otvorené:')
        ->and($sent->getTextBody())->toContain('4. 3. 2026 13:00')->toContain('Otvoriť problém')->toContain('1 hodina 35 minút')
        ->and($message->url)->toEndWith("/acme/problems/{$problem->id}")
        ->and(app()->getLocale())->toBe('en');
});

it('restores a stored message', function (): void {
    $message = message();
    $stored = json_decode(json_encode(MessageCodec::encode($message)), true);

    expect(MessageCodec::decode($stored))->toEqual($message);
});
