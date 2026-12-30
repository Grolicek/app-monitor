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

    public function publish(string $topic, string $message): bool
    {
        if (! $this->isReady()) {
            return false;
        }

        try {
            if (function_exists('mercure_publish')) {
                mercure_publish($topic, $message, true);
            } else {
                $this->send($topic, $message);
            }

            return true;
        } catch (Throwable $exception) {
            $this->rest($exception);

            return false;
        }
    }

    private function send(string $topic, string $message): void
    {
        $this->http
            ->asForm()
            ->withToken($this->tokens->forPublisher())
            ->withoutRedirecting()
            ->connectTimeout(self::CONNECT_SECONDS)
            ->timeout(self::ANSWER_SECONDS)
            ->post($this->address, ['topic' => $topic, 'data' => $message, 'private' => 'on'])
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
