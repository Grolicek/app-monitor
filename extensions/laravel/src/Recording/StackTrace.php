<?php

declare(strict_types=1);

namespace Monitor\Laravel\Recording;

use Illuminate\Foundation\Bootstrap\HandleExceptions;
use SplFileObject;
use Throwable;

final readonly class StackTrace
{
    private const int MAXIMUM_FRAMES = 60;

    private const int MAXIMUM_CODE_FRAMES = 10;

    private const int LINES_AROUND = 5;

    private const int LONGEST_LINE = 300;

    private string $basePath;

    private string $vendorPath;

    public function __construct(string $basePath, private bool $includesSourceCode)
    {
        $this->basePath = $basePath.DIRECTORY_SEPARATOR;
        $this->vendorPath = $this->basePath.'vendor'.DIRECTORY_SEPARATOR;
    }

    /**
     * @return array{string, int}
     */
    public function location(Throwable $exception): array
    {
        $file = $exception->getFile();
        $line = $exception->getLine();

        if (! $this->isApplicationFile($file)) {
            foreach ($exception->getTrace() as $frame) {
                if ($this->isApplicationFile($frame['file'] ?? '')) {
                    return [$this->relative($frame['file']), $frame['line'] ?? 0];
                }
            }
        }

        return [$this->relative($file), $line];
    }

    /**
     * @return list<array{file: string, source: string, code: array<int, string>|null}>
     */
    public function frames(Throwable $exception): array
    {
        $frames = [$this->frame($exception->getFile(), $exception->getLine(), '', true)];
        $codeFrames = $frames[0]['code'] === null ? 0 : 1;

        foreach ($exception->getTrace() as $index => $frame) {
            if (count($frames) >= self::MAXIMUM_FRAMES) {
                break;
            }

            if ($index < 2 && ($frame['class'] ?? '') === HandleExceptions::class) {
                continue;
            }

            $source = ($frame['class'] ?? '').($frame['type'] ?? '').$frame['function'].'()';
            $entry = $this->frame($frame['file'] ?? null, $frame['line'] ?? null, $source, $codeFrames < self::MAXIMUM_CODE_FRAMES);
            $codeFrames += $entry['code'] === null ? 0 : 1;
            $frames[] = $entry;
        }

        return $frames;
    }

    /**
     * @return array{file: string, source: string, code: array<int, string>|null}
     */
    private function frame(?string $file, ?int $line, string $source, bool $mayReadCode): array
    {
        if ($file === null) {
            return ['file' => '[internal function]', 'source' => $source, 'code' => null];
        }

        return [
            'file' => $this->relative($file).($line === null ? '' : ":{$line}"),
            'source' => $source,
            'code' => $mayReadCode && $line !== null && $this->includesSourceCode ? $this->code($file, $line) : null,
        ];
    }

    /**
     * @return array<int, string>|null
     */
    private function code(string $file, int $line): ?array
    {
        if (! $this->isApplicationFile($file)) {
            return null;
        }

        try {
            $source = new SplFileObject($file);
            $first = max(1, $line - self::LINES_AROUND);
            $source->seek($first - 1);
            $code = [];

            for ($number = $first; $number <= $line + self::LINES_AROUND && ! $source->eof(); $number++) {
                $code[$number] = mb_strcut(rtrim((string) $source->current(), "\r\n"), 0, self::LONGEST_LINE);
                $source->next();
            }

            return $code;
        } catch (Throwable) {
            return null;
        }
    }

    private function isApplicationFile(string $file): bool
    {
        return str_starts_with($file, $this->basePath)
            && ! str_starts_with($file, $this->vendorPath)
            && $file !== $this->basePath.'artisan'
            && $file !== $this->basePath.'public'.DIRECTORY_SEPARATOR.'index.php';
    }

    private function relative(string $file): string
    {
        return str_starts_with($file, $this->basePath) ? substr($file, strlen($this->basePath)) : $file;
    }
}
