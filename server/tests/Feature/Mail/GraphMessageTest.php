<?php

declare(strict_types=1);

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Sleep;

require_once __DIR__.'/helpers.php';

beforeEach(function (): void {
    Http::preventStrayRequests();
    Sleep::fake();
    useGraph();
});

function richMail(): void
{
    Mail::send([], [], function (Message $message): void {
        $image = $message->embedData('picture-bytes', 'logo.png', 'image/png');
        $message->subject('Žltý kôň')->to('ann@example.com', 'Ann')->cc('cid@example.com')->bcc('hidden@example.com', 'Hidden')
            ->replyTo('answers@example.com', 'Answers')->priority(1)
            ->attachData('a,b', 'data.csv', ['mime' => 'text/csv']);
        $message->text('Plain words')->html("<p>Rich words</p><img src=\"{$image}\">");
        $message->getHeaders()->addTextHeader('Auto-Submitted', 'auto-generated');
        $message->getHeaders()->addTextHeader('X-Origin', 'monitor');
    });
}

it('sends JSON that leaves no copy in Sent Items', function (): void {
    fakeGraph();
    richMail();
    $request = lastRequest();
    $message = $request['message'];
    $attachments = collect($message['attachments'])->keyBy('contentType');
    $image = $attachments['image/png'];

    expect($request->hasHeader('Content-Type', 'application/json'))->toBeTrue()
        ->and($request['saveToSentItems'])->toBeFalse()
        ->and($message)->toMatchArray([
            'subject' => 'Žltý kôň',
            'from' => ['emailAddress' => ['address' => 'monitor@example.com', 'name' => 'Monitor']],
            'toRecipients' => [['emailAddress' => ['address' => 'ann@example.com', 'name' => 'Ann']]],
            'ccRecipients' => [['emailAddress' => ['address' => 'cid@example.com']]],
            'bccRecipients' => [['emailAddress' => ['address' => 'hidden@example.com', 'name' => 'Hidden']]],
            'replyTo' => [['emailAddress' => ['address' => 'answers@example.com', 'name' => 'Answers']]],
            'importance' => 'high',
            'internetMessageHeaders' => [['name' => 'X-Origin', 'value' => 'monitor']],
            'singleValueExtendedProperties' => [[
                'id' => 'String {00020386-0000-0000-C000-000000000046} Name Auto-Submitted', 'value' => 'auto-generated',
            ]],
        ])
        ->and($message['body']['contentType'])->toBe('HTML')
        ->and($image['isInline'])->toBeTrue()
        ->and($message['body']['content'])->toContain("src=\"cid:{$image['contentId']}\"")
        ->and(base64_decode($image['contentBytes']))->toBe('picture-bytes')
        ->and($attachments['text/csv'])->toMatchArray(['name' => 'data.csv', 'contentBytes' => base64_encode('a,b')])
        ->and($attachments['text/csv'])->not->toHaveKey('isInline');
});

it('sends the whole MIME message when a copy is wanted', function (): void {
    useGraph(['save_to_sent_items' => 'true']);
    fakeGraph();
    richMail();
    $request = lastRequest();
    $mime = (string) base64_decode($request->body(), true);
    preg_match('/Content-ID: <([^>]+)>/', $mime, $contentId);

    expect($request->hasHeader('Content-Type', 'text/plain'))->toBeTrue()
        ->and($mime)->toContain('From: Monitor <monitor@example.com>')->toContain('To: Ann <ann@example.com>')
        ->toContain('Cc: cid@example.com')->toContain('Bcc: Hidden <hidden@example.com>')->toContain('Reply-To: Answers <answers@example.com>')
        ->toContain('Auto-Submitted: auto-generated')->toContain('X-Origin: monitor')
        ->toContain('multipart/alternative')->toContain('Plain words')->toContain('Rich words')
        ->toContain('filename=data.csv')->toContain(base64_encode('picture-bytes'))
        ->toContain('cid:'.$contentId[1])
        ->and(substr_count($mime, 'Bcc:'))->toBe(1);
});

it('sends a text without HTML as text', function (): void {
    fakeGraph();
    sendMail();

    expect(lastRequest()['message']['body'])->toBe(['contentType' => 'Text', 'content' => 'Hello']);
});

it('renews a refused token once', function (): void {
    fakeGraph(Http::sequence()->push('', 401)->push('', 202));
    sendMail();
    Http::assertSentCount(4);
});

it('gives up after the second refused token', function (): void {
    fakeGraph(fn () => Http::response('', 401));

    expect(failureText())->toContain('refused the token');
    Http::assertSentCount(4);
});

it('waits as long as a busy server asks for', function (int $status, array $headers, int $seconds): void {
    $this->freezeSecond();
    fakeGraph(Http::sequence()->push('', $status, $headers)->push('', 202));
    sendMail();

    Sleep::assertSequence([Sleep::for($seconds)->seconds()]);
})->with([
    [429, ['Retry-After' => '3'], 3],
    [503, ['Retry-After' => '0'], 1],
    [503, [], 1],
]);

it('leaves a longer wait to the next attempt of the job', function (string $retryAfter): void {
    fakeGraph(fn () => Http::response('', 429, ['Retry-After' => $retryAfter]));

    expect(failureText())->toBe('Microsoft limits the number of requests at the moment.');
    Sleep::assertNeverSlept();
    Http::assertSentCount(2);
})->with(['120', fn (): string => now()->addMinutes(2)->toRfc7231String()]);

it('waits only once', function (): void {
    fakeGraph(fn () => Http::response('', 503, ['Retry-After' => '2']));

    expect(failureText())->toBe('The service of Microsoft is not available at the moment.');
    Sleep::assertSleptTimes(1);
    Http::assertSentCount(3);
});

it('explains what Graph refused', function (int $status, ?string $code, string $text): void {
    fakeGraph(fn () => Http::response(['error' => ['code' => $code, 'message' => 'Leaked '.TOKEN]], $status));

    expect(failureText())->toContain($text)->not->toContain(TOKEN);
})->with([
    [403, 'ErrorAccessDenied', 'application permission Mail.Send'],
    [403, 'ErrorSendAsDenied', 'MAIL_FROM_ADDRESS'],
    [404, 'ErrorInvalidUser', 'did not find the mailbox'],
    [404, 'ResourceNotFound', 'did not find the mailbox'],
    [400, 'ErrorInvalidRecipients', 'invalid address'],
    [413, null, 'larger than Microsoft Graph accepts'],
    [400, 'Odd', 'status 400'],
    [302, null, 'status 302'],
]);

it('takes a new token after a missing permission was granted', function (): void {
    fakeGraph(Http::sequence()->push('', 403)->push('', 202));

    expect(failureText())->toContain('Mail.Send')->and(failureText())->toBe('The message was sent.');
    Http::assertSentCount(4);
});

it('refuses a message above the limit before it asks Microsoft', function (): void {
    Http::fake();
    $build = fn (Message $message) => $message->attachData(random_bytes(3_200_000), 'large.bin');

    expect(fn () => sendMail($build))->toThrow('4 MB');
    Http::assertNothingSent();
});

it('names a connection that failed', function (): void {
    fakeGraph(fn () => throw new ConnectionException('cURL error 28 with '.TOKEN));

    expect(failureText())->toBe('Microsoft did not answer in time.');
});

it('sets a limit for the time of every request', function (): void {
    $limits = [];
    Http::fake(function (Request $request, array $options) use (&$limits) {
        $limits[] = [$options['connect_timeout'], $options['timeout'], $options['allow_redirects']];

        return Http::response(['access_token' => TOKEN, 'expires_in' => 3599]);
    });
    sendMail();

    expect($limits)->toBe([[5, 10, false], [5, 20, false]]);
});
