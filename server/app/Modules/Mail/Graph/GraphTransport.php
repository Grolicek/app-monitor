<?php

declare(strict_types=1);

namespace App\Modules\Mail\Graph;

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Sleep;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;

final class GraphTransport extends AbstractTransport
{
    private const int CONNECT_SECONDS = 5;

    private const int TIMEOUT_SECONDS = 20;

    /** Together with the timeouts this keeps one message below the 60 seconds of its job. */
    private const int LAST_RETRY_AFTER_SECONDS = 20;

    private const int LONGEST_WAIT_SECONDS = 5;

    private const int MAXIMUM_REQUEST_BYTES = 4 * 1024 * 1024;

    public function __construct(
        private readonly Factory $http,
        private readonly GraphToken $token,
        private readonly GraphSettings $settings,
    ) {
        parent::__construct();
    }

    public function __toString(): string
    {
        return 'graph';
    }

    protected function doSend(SentMessage $message): void
    {
        $missing = $this->settings->missing();

        if ($missing !== []) {
            throw GraphFailure::incomplete($missing);
        }

        $payload = GraphMessage::from($message, $this->settings->savesToSentItems);

        if (strlen($payload->body) > self::MAXIMUM_REQUEST_BYTES) {
            throw GraphFailure::tooLarge();
        }

        $response = $this->postWithRetries($payload);

        if (! $response->successful()) {
            throw $this->failureOf($response);
        }
    }

    private function postWithRetries(GraphMessage $payload): Response
    {
        $startedAt = hrtime(true);
        $hasNewToken = false;
        $hasWaited = false;

        while (true) {
            $response = $this->post($payload);
            $mayRetry = (hrtime(true) - $startedAt) / 1e9 < self::LAST_RETRY_AFTER_SECONDS;

            if ($mayRetry && ! $hasNewToken && $response->status() === 401) {
                $this->token->forget($this->settings);
                $hasNewToken = true;

                continue;
            }

            if ($mayRetry && ! $hasWaited && $this->isBusy($response) && $this->waitOf($response) <= self::LONGEST_WAIT_SECONDS) {
                Sleep::for($this->waitOf($response))->seconds();
                $hasWaited = true;

                continue;
            }

            return $response;
        }
    }

    private function post(GraphMessage $payload): Response
    {
        $token = $this->token->get($this->settings);

        try {
            return $this->http
                ->withToken($token)
                ->acceptJson()
                ->withoutRedirecting()
                ->connectTimeout(self::CONNECT_SECONDS)
                ->timeout(self::TIMEOUT_SECONDS)
                ->withBody($payload->body, $payload->contentType)
                ->post($this->settings->sendUrl());
        } catch (ConnectionException) {
            throw GraphFailure::unreachable();
        }
    }

    private function isBusy(Response $response): bool
    {
        return in_array($response->status(), [429, 503], true);
    }

    private function waitOf(Response $response): int
    {
        $value = trim($response->header('Retry-After'));

        if (ctype_digit($value)) {
            return max(1, (int) $value);
        }

        $moment = $value === '' ? false : strtotime($value);

        return $moment === false ? 1 : max(1, $moment - CarbonImmutable::now()->getTimestamp());
    }

    private function failureOf(Response $response): GraphFailure
    {
        $status = $response->status();

        if (in_array($status, [401, 403], true)) {
            $this->token->forget($this->settings);
        }

        return match ($response->json('error.code')) {
            'ErrorSendAsDenied' => GraphFailure::senderRefused(),
            'ErrorInvalidRecipients' => GraphFailure::recipientsRefused(),
            'ErrorMessageSizeExceeded' => GraphFailure::tooLarge(),
            'ErrorInvalidUser', 'MailboxNotEnabledForRESTAPI', 'MailboxNotSupportedForRESTAPI' => GraphFailure::mailboxMissing(),
            default => match (true) {
                $status === 401 => GraphFailure::tokenRefused(),
                $status === 403 => GraphFailure::permissionMissing(),
                $status === 404 => GraphFailure::mailboxMissing(),
                $status === 413 => GraphFailure::tooLarge(),
                $status === 429 => GraphFailure::throttled(),
                $status >= 500 => GraphFailure::unavailable(),
                default => GraphFailure::refused($status),
            },
        };
    }
}
