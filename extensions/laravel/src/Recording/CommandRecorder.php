<?php

declare(strict_types=1);

namespace Monitor\Laravel\Recording;

use DateTimeInterface;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Support\Str;
use Symfony\Component\Console\Input\InputInterface;
use Throwable;

final class CommandRecorder
{
    private const array SILENT_COMMANDS = [
        'about', 'completion', 'db', 'docs', 'env', 'env:*', 'help', 'inspire', 'list', 'pail', 'serve', 'test', 'tinker', 'up', 'down',
        '*:cache', '*:clear', '*:list', '*:status', 'clear-compiled', 'optimize', 'package:discover', 'vendor:publish', 'make:*',
        'horizon', 'horizon:*', 'monitor:*', 'nightwatch:*', 'octane:*', 'queue:*', 'reverb:*', 'schedule:*', 'inertia:*', 'invoke-serialized-closure',
    ];

    private ?string $command = null;

    private bool $isSilent = true;

    public function __construct(private readonly Recorder $recorder) {}

    public function starting(CommandStarting $event): void
    {
        try {
            if ($this->command !== null) {
                return;
            }

            $this->command = (string) $event->command;
            $this->isSilent = $this->command === ''
                || Str::is(self::SILENT_COMMANDS, $this->command)
                || $this->recorder->ignores($this->command);

            if (! $this->isSilent) {
                $this->recorder->begin('command', $this->command);
            }
        } catch (Throwable) {
            return;
        }
    }

    public function finished(DateTimeInterface $startedAt, InputInterface $input, int $status): void
    {
        try {
            if ($this->command !== null && ! $this->isSilent) {
                $execution = $this->recorder->execution();

                $this->recorder->recordExecution('command', $execution->startedAt, $this->command, [
                    'name' => $this->command,
                    'command' => $this->command,
                    'exit_code' => $status < 0 || $status > 255 ? 255 : $status,
                    'duration' => $execution->elapsedMicroseconds(),
                    'exceptions' => $execution->exceptions,
                    'peak_memory_usage' => memory_get_peak_usage(true),
                    'exception_preview' => $execution->exceptionMessage,
                ]);
            }
        } catch (Throwable) {
        } finally {
            $this->command = null;
            $this->recorder->finish();
        }
    }
}
