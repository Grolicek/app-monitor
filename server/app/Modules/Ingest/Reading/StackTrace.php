<?php

declare(strict_types=1);

namespace App\Modules\Ingest\Reading;

/**
 * Reads the stack trace of an official record, of a plain JSON event or of a Node error text into one shape.
 */
final readonly class StackTrace
{
    private const int MAXIMUM_FRAMES = 60;

    private const int MAXIMUM_CODE_LINES = 15;

    private const string LIBRARY_FILE = '#(?:^|/)(?:vendor|node_modules)/|^node:|^\[|^<|^internal/|(?:^|/)public/index\.php|(?:^|/)artisan(?::|$)#';

    public function __construct(private Redactor $redactor) {}

    /**
     * @return list<array{file: string, source: string, code: array<int, string>|null, isApplication: bool}>
     */
    public function read(mixed $trace): array
    {
        if (is_string($trace)) {
            $decoded = str_starts_with(ltrim($trace), '[') ? json_decode($trace, true, 8) : null;
            $trace = is_array($decoded) ? $decoded : $this->framesOfText($trace);
        }

        if (! is_array($trace)) {
            return [];
        }

        $frames = [];

        foreach (array_slice($trace, 0, self::MAXIMUM_FRAMES) as $frame) {
            $frame = $this->frame(Fields::from($frame));

            if ($frame !== null) {
                $frames[] = $frame;
            }
        }

        return $frames;
    }

    public static function normalizePath(string $file): string
    {
        return str_replace('\\', '/', $file);
    }

    public static function isApplicationFile(string $file): bool
    {
        return $file !== '' && preg_match(self::LIBRARY_FILE, $file) !== 1;
    }

    /**
     * @return array{file: string, source: string, code: array<int, string>|null, isApplication: bool}|null
     */
    private function frame(Fields $frame): ?array
    {
        $file = $frame->text('file', 500);

        if ($file === null) {
            return null;
        }

        $file = self::normalizePath($file);
        $line = $frame->integer('line');
        $isApplication = self::isApplicationFile($file);

        return [
            'file' => $line === null ? $file : "{$file}:{$line}",
            'source' => $this->redactor->text($frame->text('source', 500) ?? $frame->text('function', 500), 500) ?? '',
            'code' => $isApplication ? $this->code($frame->list('code')) : null,
            'isApplication' => $isApplication,
        ];
    }

    /**
     * @param  array<array-key, mixed>  $lines
     * @return array<int, string>|null
     */
    private function code(array $lines): ?array
    {
        $code = [];

        foreach (array_slice($lines, 0, self::MAXIMUM_CODE_LINES, true) as $number => $line) {
            if (is_int($number) && is_string($line)) {
                $code[$number] = $this->redactor->text(rtrim(str_replace("\0", '', $line)), 300) ?? '';
            }
        }

        return $code === [] ? null : $code;
    }

    /**
     * @return list<array{file: string, source: string}>
     */
    private function framesOfText(string $text): array
    {
        $frames = [];

        foreach (array_slice(explode("\n", $text, 201), 0, 200) as $line) {
            $line = Fields::shorten(trim($line), 1000);

            if (preg_match('/^at (?:(.{1,400}) \()?([^()]{1,500}?:\d+)(?::\d+)?\)?$/', $line, $match) === 1) {
                $frames[] = ['file' => str_replace('file://', '', $match[2]), 'source' => $match[1]];
            }
        }

        return $frames;
    }
}
