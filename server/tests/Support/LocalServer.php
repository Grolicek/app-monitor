<?php

declare(strict_types=1);

namespace Tests\Support;

use RuntimeException;

/** Runs a small PHP script that listens on a free port and prints that port first. */
final class LocalServer
{
    /** @var resource */
    private $process;

    /** @var resource */
    private $output;

    public readonly int $port;

    public function __construct(string $script, string ...$arguments)
    {
        $process = proc_open([PHP_BINARY, __DIR__."/Servers/{$script}", ...$arguments], [1 => ['pipe', 'w']], $pipes);

        if ($process === false) {
            throw new RuntimeException("The script {$script} did not start.");
        }

        $this->process = $process;
        $this->output = $pipes[1];
        $this->port = (int) fgets($this->output);
    }

    public function received(): string
    {
        return (string) stream_get_contents($this->output);
    }

    public function __destruct()
    {
        proc_terminate($this->process);
    }
}
