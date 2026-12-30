<?php

declare(strict_types=1);

namespace Monitor\Laravel\Server;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Sleep;

/**
 * Talks to the monitor itself. Only commands use it, never a request or a job.
 */
final readonly class ServerClient
{
    private const int CONNECT_SECONDS = 5;

    private const int TOTAL_SECONDS = 10;

    private const array PAUSES_IN_SECONDS = [2, 4, 8, 16];

    public function __construct(private Factory $http) {}

    public function checkToken(string $url, #[\SensitiveParameter] string $token): ServerAnswer
    {
        return $this->post($url, $token, '/api/agent-auth', []);
    }

    /**
     * A restart of the monitor takes a few seconds, so an announcement waits for its end.
     *
     * @param  array<string, string|null>  $deployment
     */
    public function announce(string $url, #[\SensitiveParameter] string $token, array $deployment): ServerAnswer
    {
        $answer = $this->post($url, $token, '/api/deployments', $deployment);

        foreach (self::PAUSES_IN_SECONDS as $seconds) {
            if (! $answer->isTemporary()) {
                break;
            }

            Sleep::for($seconds)->seconds();
            $answer = $this->post($url, $token, '/api/deployments', $deployment);
        }

        return $answer;
    }

    /**
     * @param  array<string, string|null>  $body
     */
    private function post(string $url, #[\SensitiveParameter] string $token, string $path, array $body): ServerAnswer
    {
        if (preg_match('#^https?://[^\s/]+#i', $url) !== 1) {
            return ServerAnswer::WrongAddress;
        }

        try {
            $response = $this->http
                ->connectTimeout(self::CONNECT_SECONDS)
                ->timeout(self::TOTAL_SECONDS)
                ->withoutRedirecting()
                ->acceptJson()
                ->withToken($token)
                ->withBody(json_encode((object) $body, JSON_THROW_ON_ERROR), 'application/json')
                ->post(rtrim($url, '/').$path);
        } catch (ConnectionException) {
            return ServerAnswer::Unreachable;
        }

        return $this->answer($response);
    }

    private function answer(Response $response): ServerAnswer
    {
        return match (true) {
            $response->successful() => ServerAnswer::Accepted,
            in_array($response->status(), [401, 403], true) => ServerAnswer::WrongToken,
            $response->status() === 429 => ServerAnswer::TooManyRequests,
            $response->serverError() => ServerAnswer::Failing,
            default => ServerAnswer::NotTheMonitor,
        };
    }
}
