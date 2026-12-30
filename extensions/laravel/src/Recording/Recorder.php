<?php

declare(strict_types=1);

namespace Monitor\Laravel\Recording;

use Closure;
use Illuminate\Support\Str;
use Monitor\Laravel\Sending\Delivery;
use Throwable;

/**
 * Collects the records of one request, job, task or command and hands them over at its end.
 */
final class Recorder
{
    private const int MAXIMUM_RECORDS = 500;

    private const int MAXIMUM_RECORD_BYTES = 1_000_000;

    private const int MAXIMUM_MESSAGE_BYTES = 2_000_000;

    private const int LONGEST_WAIT_SECONDS = 5;

    private const int JSON_FLAGS = JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR
        | JSON_PRESERVE_ZERO_FRACTION | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;

    /** @var list<array<string, mixed>> */
    private array $records = [];

    /** @var list<Closure(array<string, mixed>): (array<string, mixed>|null|false)> */
    private array $callbacks = [];

    private Execution $execution;

    private bool $isSending = false;

    private bool $sendsAtShutdown = false;

    private int $sentAt;

    private ?string $server = null;

    /**
     * @param  list<string>  $ignored
     */
    public function __construct(
        private readonly Delivery $delivery,
        public readonly bool $isEnabled,
        private readonly bool $isLongRunning,
        private readonly string $release,
        private array $ignored = [],
    ) {
        $this->execution = new Execution;
        $this->sentAt = time();
    }

    public function execution(): Execution
    {
        return $this->execution;
    }

    public function begin(string $source, string $preview, ?string $traceId = null): Execution
    {
        return $this->execution = new Execution($source, $preview, $traceId);
    }

    /**
     * @param  array<string, mixed>  $record
     */
    public function record(array $record): void
    {
        if (! $this->isEnabled || $this->isSending) {
            return;
        }

        $this->makeRoom();

        if (count($this->records) >= self::MAXIMUM_RECORDS) {
            return;
        }

        $this->records[] = $record;
        $this->sendAtShutdown();
    }

    /**
     * Fill the fields that every record of the framework shares.
     *
     * @param  array<string, mixed>  $fields
     */
    public function recordExecution(string $type, float $timestamp, string $group, array $fields): void
    {
        $this->record([
            'v' => 1,
            't' => $type,
            'timestamp' => $timestamp,
            'deploy' => $this->release,
            'server' => $this->server(),
            '_group' => hash('xxh128', $group),
            'trace_id' => $this->execution->traceId(),
            ...$fields,
        ]);
    }

    public function finish(): void
    {
        $this->flush();
        $this->execution = new Execution;
    }

    public function flush(): void
    {
        if ($this->records === [] || $this->isSending) {
            return;
        }

        $records = $this->records;
        $this->records = [];
        $this->sendNow($records);
    }

    /**
     * @param  list<array<string, mixed>>  $records
     */
    public function sendNow(array $records): bool
    {
        if (! $this->isEnabled || $this->isSending) {
            return false;
        }

        $this->isSending = true;
        $this->sentAt = time();

        try {
            $isSent = true;

            foreach ($this->messages($records) as $message) {
                $isSent = $this->delivery->send("[{$message}]") && $isSent;
            }

            return $isSent;
        } catch (Throwable) {
            return false;
        } finally {
            $this->isSending = false;
        }
    }

    public function beforeSend(Closure $callback): void
    {
        $this->callbacks[] = $callback;
    }

    public function ignore(string ...$names): void
    {
        $this->ignored = array_values(array_unique([...$this->ignored, ...$names]));
    }

    public function ignores(string $name): bool
    {
        return $this->ignored !== [] && Str::is($this->ignored, $name);
    }

    public function ignoresException(Throwable $exception): bool
    {
        foreach ($this->ignored as $name) {
            if ($exception instanceof $name) {
                return true;
            }
        }

        return $this->ignores($exception::class);
    }

    public function release(): string
    {
        return $this->release;
    }

    public function server(): string
    {
        return $this->server ??= (string) gethostname();
    }

    private function makeRoom(): void
    {
        if (! $this->isLongRunning) {
            return;
        }

        $isFull = count($this->records) >= self::MAXIMUM_RECORDS;
        $isOverdue = $this->records !== [] && time() - $this->sentAt >= self::LONGEST_WAIT_SECONDS;

        if ($isFull || $isOverdue) {
            $this->flush();
        }
    }

    /**
     * A fatal error or an exit skips the usual end, so the last records leave at shutdown.
     */
    private function sendAtShutdown(): void
    {
        if ($this->sendsAtShutdown) {
            return;
        }

        $this->sendsAtShutdown = true;
        register_shutdown_function($this->flush(...));
    }

    /**
     * @param  list<array<string, mixed>>  $records
     * @return iterable<string>
     */
    private function messages(array $records): iterable
    {
        $message = '';

        foreach ($records as $record) {
            $encoded = $this->encode($record);

            if ($encoded === null) {
                continue;
            }

            if ($message !== '' && strlen($message) + strlen($encoded) > self::MAXIMUM_MESSAGE_BYTES) {
                yield $message;
                $message = '';
            }

            $message .= $message === '' ? $encoded : ",{$encoded}";
        }

        if ($message !== '') {
            yield $message;
        }
    }

    /**
     * @param  array<string, mixed>  $record
     */
    private function encode(array $record): ?string
    {
        foreach ($this->callbacks as $callback) {
            try {
                $record = $callback($record);
            } catch (Throwable) {
                return null;
            }

            if (! is_array($record)) {
                return null;
            }
        }

        $encoded = json_encode($record, self::JSON_FLAGS);

        return $encoded === false || strlen($encoded) > self::MAXIMUM_RECORD_BYTES ? null : $encoded;
    }
}
