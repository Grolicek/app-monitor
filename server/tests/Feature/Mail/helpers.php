<?php

declare(strict_types=1);

use App\Modules\Mail\MailFailureText;
use Illuminate\Http\Client\Request;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

const SECRET = 'very-secret-client-value';
const TOKEN = 'header.token-of-the-app.signature';

/**
 * @param  array<string, mixed>  $settings
 */
function useGraph(array $settings = []): void
{
    config([
        'mail.default' => 'graph',
        'mail.from' => ['address' => 'monitor@example.com', 'name' => 'Monitor'],
        'mail.mailers.graph' => [
            'transport' => 'graph', 'tenant' => 'tenant-1', 'client_id' => 'client-1', 'client_secret' => SECRET,
            'mailbox' => 'monitor@example.com', ...$settings,
        ],
    ]);
    Mail::purge('graph');
}

function fakeGraph(mixed $answer = null): void
{
    Http::fake([
        'login.microsoftonline.com/*' => fn () => Http::response(['access_token' => TOKEN, 'expires_in' => 3599, 'token_type' => 'Bearer']),
        'graph.microsoft.com/*' => $answer ?? fn () => Http::response('', 202),
    ]);
}

function sendMail(?Closure $build = null): void
{
    Mail::raw('Hello', function (Message $message) use ($build): void {
        $message->to('ann@example.com')->subject('Greeting');
        $build?->__invoke($message);
    });
}

function failureText(): string
{
    try {
        sendMail();
    } catch (Throwable $failure) {
        return MailFailureText::of($failure);
    }

    return 'The message was sent.';
}

function lastRequest(): Request
{
    return Http::recorded()->last()[0];
}

function temporaryFile(string $content): string
{
    $path = (string) tempnam(sys_get_temp_dir(), 'mail');
    file_put_contents($path, $content);
    register_shutdown_function(fn (): bool => unlink($path));

    return $path;
}
