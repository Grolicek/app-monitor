<?php

declare(strict_types=1);

namespace App\Modules\Ingest\Reading;

/**
 * Reads an exception and gives it a group key that survives moved lines, new releases and changing values.
 */
final readonly class ExceptionReader
{
    private const array ENGINE_CLASSES = [
        'ErrorException', 'Error', 'TypeError', 'ValueError', 'ArgumentCountError', 'ArithmeticError', 'DivisionByZeroError',
        'UnhandledMatchError', 'ReferenceError', 'RangeError', 'SyntaxError',
    ];

    private const string CLOSURE = '{closure}';

    private const array VARIABLE_PARTS = [
        '/"[^"]{0,500}"|\'[^\']{0,500}\'|`[^`]{0,500}`/' => '*',
        '/\b[0-9a-f]{8}-[0-9a-f-]{27}\b/i' => '*',
        '/(?:[A-Za-z]:)?(?:[\/\\\\][\w.@%-]{1,200}){2,}/' => '*',
        '/\b(?:0x)?[0-9a-f]*\d[0-9a-f]*\b/i' => '*',
        '/\s+/' => ' ',
    ];

    public function __construct(private Redactor $redactor, private StackTrace $trace) {}

    /**
     * @return array{groupKey: string, name: string, payload: array<string, mixed>}|null
     */
    public function read(Fields $exception): ?array
    {
        $class = $exception->text('class', 255);

        if ($class === null) {
            return null;
        }

        $message = $this->redactor->text($exception->text('message', 2000));
        $file = StackTrace::normalizePath($exception->text('file', 500) ?? '');
        $line = $exception->integer('line');
        $trace = $this->trace->read($exception->has('trace') ? $this->rawTrace($exception) : null);

        if ($trace === [] && $file !== '') {
            $trace = $this->trace->read([['file' => $file, 'line' => $line]]);
        }

        return [
            'groupKey' => $this->groupKey($class, $message ?? '', $trace),
            'name' => Fields::shorten($message === null ? $class : "{$class}: {$message}", 300),
            'payload' => [
                'exceptionClass' => $class,
                'message' => $message ?? '',
                'file' => $file,
                'line' => $line,
                'trace' => $trace,
            ],
        ];
    }

    private function rawTrace(Fields $exception): mixed
    {
        $frames = $exception->list('trace');

        return $frames === [] ? $exception->text('trace', 2_000_000) : $frames;
    }

    /**
     * @param  list<array{file: string, source: string, code: array<int, string>|null, isApplication: bool}>  $trace
     */
    private function groupKey(string $class, string $message, array $trace): string
    {
        $stableMessage = self::stableMessage($message);

        foreach ($trace as $index => $frame) {
            if (! $frame['isApplication']) {
                continue;
            }

            $function = $this->stableFunction($this->enclosingFunction($trace, $index));
            $place = $this->stableFile($frame['file'])."|{$function}";
            $placeIsTooWide = $function === self::CLOSURE || in_array($class, self::ENGINE_CLASSES, true);

            return $placeIsTooWide
                ? "exception|{$class}|{$place}|{$stableMessage}"
                : "exception|{$class}|{$place}";
        }

        return "exception|{$class}|{$stableMessage}";
    }

    /**
     * A PHP trace names the called function, so the function around a frame stands one frame below it. Its first frame
     * has no source, which tells it apart from a Node trace.
     *
     * @param  list<array{file: string, source: string, code: array<int, string>|null, isApplication: bool}>  $trace
     */
    private function enclosingFunction(array $trace, int $index): string
    {
        $namesCalledFunction = $trace[0]['source'] === '';

        return $trace[$namesCalledFunction ? $index + 1 : $index]['source'] ?? '';
    }

    private function stableFile(string $file): string
    {
        $withoutLine = preg_replace('/(?::\d+)+$/', '', $file) ?? $file;

        return preg_replace('#^.*/releases/[^/]+/#', '', $withoutLine) ?? $withoutLine;
    }

    private function stableFunction(string $source): string
    {
        if (str_contains($source, '{closure')) {
            return self::CLOSURE;
        }

        return explode('(', $source, 2)[0];
    }

    public static function stableMessage(string $message): string
    {
        $stable = preg_replace(array_keys(self::VARIABLE_PARTS), array_values(self::VARIABLE_PARTS), $message) ?? '';

        return Fields::shorten(trim($stable), 200);
    }
}
