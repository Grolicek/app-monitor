<?php

declare(strict_types=1);

namespace Monitor\Laravel\Sending;

use Throwable;

final class LocalSocket implements Delivery
{
    private const string PING = 'PING';

    private const string ACKNOWLEDGEMENT = '2:OK';

    private const int REST_SECONDS = 10;

    private const int CHUNK_BYTES = 65_536;

    private int $restsUntil = 0;

    private readonly string $tokenHash;

    public function __construct(
        private readonly string $address,
        #[\SensitiveParameter] string $token,
        private readonly float $timeout,
        private readonly string $restMarker,
    ) {
        $this->tokenHash = substr(hash('xxh128', $token), 0, 7);
    }

    public function send(string $records): bool
    {
        try {
            if ($this->isResting()) {
                return false;
            }

            $deadline = microtime(true) + $this->timeout;
            $stream = $this->connect($this->timeout);

            if ($stream === null) {
                $this->rest($deadline);

                return false;
            }

            $isWritten = $this->write($stream, $this->frame($records), $deadline);
            fclose($stream);

            if (! $isWritten) {
                $this->rest($deadline);
            }

            return $isWritten;
        } catch (Throwable) {
            return false;
        }
    }

    public function isAlive(): bool
    {
        try {
            $timeout = 2.0;
            $stream = $this->connect($timeout);

            if ($stream === null) {
                return false;
            }

            stream_set_timeout($stream, (int) $timeout);
            fwrite($stream, $this->frame(self::PING));
            $answer = stream_get_contents($stream, strlen(self::ACKNOWLEDGEMENT));
            fclose($stream);

            return $answer === self::ACKNOWLEDGEMENT;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * @return resource|null
     */
    private function connect(float $timeout)
    {
        $stream = @stream_socket_client("tcp://{$this->address}", $code, $message, $timeout);

        return $stream === false ? null : $stream;
    }

    private function frame(string $payload): string
    {
        $body = "v1:{$this->tokenHash}:{$payload}";

        return strlen($body).':'.$body;
    }

    /**
     * @param  resource  $stream
     */
    private function write($stream, string $message, float $deadline): bool
    {
        stream_set_blocking($stream, false);
        $length = strlen($message);
        $offset = 0;

        while ($offset < $length) {
            $written = @fwrite($stream, substr($message, $offset, self::CHUNK_BYTES));

            if ($written === false) {
                return false;
            }

            $offset += $written;

            if ($offset < $length && ! $this->waitUntilWritable($stream, $deadline)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  resource  $stream
     */
    private function waitUntilWritable($stream, float $deadline): bool
    {
        $remaining = $deadline - microtime(true);

        if ($remaining <= 0) {
            return false;
        }

        $read = $except = null;
        $write = [$stream];

        return (bool) @stream_select($read, $write, $except, 0, (int) ($remaining * 1_000_000));
    }

    private function isResting(): bool
    {
        if ($this->restsUntil > time()) {
            return true;
        }

        $restedAt = @filemtime($this->restMarker);

        if ($restedAt === false) {
            return false;
        }

        clearstatcache(true, $this->restMarker);

        return $restedAt + self::REST_SECONDS > time();
    }

    /**
     * A slow failure is shared with the other processes, a fast one costs them nothing.
     */
    private function rest(float $deadline): void
    {
        $this->restsUntil = time() + self::REST_SECONDS;
        $wasSlow = $deadline - microtime(true) < $this->timeout / 2;

        if ($wasSlow) {
            @touch($this->restMarker);
        }
    }
}
