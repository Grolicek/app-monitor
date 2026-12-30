<?php

declare(strict_types=1);

namespace App\Modules\Live;

use Illuminate\Http\Client\Factory;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Publishes in process inside the web server and over HTTP elsewhere. After a failure the hub is left alone for a while.
 */
final readonly class MercureHub implements Hub
{
    public const int REST_SECONDS = 10;

    private const float CONNECT_SECONDS = 0.2;

    private const float ANSWER_SECONDS = 0.5;

    public function __construct(
        private string $address,
        private string $restFile,
        private LiveTokens $tokens,
        private Factory $http,
        private LoggerInterface $log,
    ) {}

    public function isConfigured(): bool
    {
        return true;
    }

    public function isReady(): bool
    {
        clearstatcache(true, $this->restFile);
        $restsUntil = @filemtime($this->restFile);

        return $restsUntil === false || $restsUntil <= time();
    }

    public function publish(array $topics, string $message): bool
    {
        if (! $this->isReady()) {
            return false;
        }

        try {
            if (function_exists('mercure_publish')) {
                mercure_publish($topics, $message, true);
            } else {
                $this->send($topics, $message);
            }

            return true;
        } catch (Throwable $exception) {
            $this->rest($exception);

            return false;
        }
    }

    /**
     * The hub reads repeated topic fields, which the usual encoding of a form cannot write.
     *
     * @param  non-empty-list<string>  $topics
     */
    private function send(array $topics, string $message): void
    {
        $fields = [...array_map(fn (string $topic): string => 'topic='.urlencode($topic), $topics), http_build_query(['data' => $message, 'private' => 'on'])];

        $this->http
            ->withBody(implode('&', $fields), 'application/x-www-form-urlencoded')
            ->withToken($this->tokens->forPublisher())
            ->withoutRedirecting()
            ->connectTimeout(self::CONNECT_SECONDS)
            ->timeout(self::ANSWER_SECONDS)
            ->post($this->address)
            ->throw();
    }

    private function rest(Throwable $exception): void
    {
        @touch($this->restFile, time() + self::REST_SECONDS);

        try {
            $this->log->warning('The live hub did not take a signal. Open pages read again on their own.', ['reason' => $exception::class]);
        } catch (Throwable) {
            return;
        }
    }
}
