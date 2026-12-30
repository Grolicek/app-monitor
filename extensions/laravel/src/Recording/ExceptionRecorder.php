<?php

declare(strict_types=1);

namespace Monitor\Laravel\Recording;

use Exception;
use Illuminate\Container\Container;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\View\ViewException;
use Throwable;

final readonly class ExceptionRecorder
{
    private const int LONGEST_MESSAGE = 8_000;

    private const int LONGEST_PREVIEW = 255;

    private const string FAILED_COMMAND_MESSAGE = 'Scheduled command [';

    public function __construct(
        private Recorder $recorder,
        private StackTrace $trace,
    ) {}

    public function __invoke(Throwable $exception): void
    {
        try {
            $this->record($this->original($exception));
        } catch (Throwable) {
            return;
        }
    }

    private function record(Throwable $exception): void
    {
        if ($this->repeatsFailedCommand($exception)) {
            return;
        }

        $execution = $this->recorder->execution();
        $execution->exceptions++;
        $execution->exceptionMessage = mb_strcut($exception->getMessage(), 0, self::LONGEST_PREVIEW);

        if ($this->recorder->ignoresException($exception)) {
            return;
        }

        [$file, $line] = $this->trace->location($exception);
        $code = (string) $exception->getCode();

        $this->recorder->recordExecution('exception', microtime(true), $exception::class.",{$code},{$file},{$line}", [
            'v' => 3,
            'execution_source' => $execution->source,
            'execution_id' => $execution->traceId(),
            'execution_preview' => $this->preview($execution),
            'user' => CurrentUser::id(),
            'class' => $exception::class,
            'file' => $file,
            'line' => $line,
            'message' => mb_strcut($exception->getMessage(), 0, self::LONGEST_MESSAGE),
            'code' => $code,
            'trace' => json_encode($this->trace->frames($exception), JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            'handled' => $this->wasReportedByHand(),
            'php_version' => PHP_VERSION,
            'laravel_version' => Application::VERSION,
        ]);
    }

    private function original(Throwable $exception): Throwable
    {
        while ($exception instanceof ViewException && $exception->getPrevious() !== null) {
            $exception = $exception->getPrevious();
        }

        return $exception;
    }

    private function preview(Execution $execution): string
    {
        $app = Container::getInstance();
        $request = $execution->source === 'request' && $app->bound('request') ? $app->make('request') : null;

        return $request instanceof Request
            ? $request->getMethod().' '.SafePath::of($request)
            : $execution->preview;
    }

    /**
     * The schedule reports an exit code as a plain exception beside the failed task.
     */
    private function repeatsFailedCommand(Throwable $exception): bool
    {
        return $exception::class === Exception::class
            && str_starts_with($exception->getMessage(), self::FAILED_COMMAND_MESSAGE);
    }

    private function wasReportedByHand(): bool
    {
        foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 20) as $frame) {
            if ($frame['function'] === 'report' && ! isset($frame['type'])) {
                return true;
            }
        }

        return false;
    }
}
