<?php

declare(strict_types=1);

namespace App\Modules\Issues;

use App\Models\Problem;

/** Reads the hostile context of a problem into plain typed values. */
final readonly class ProblemFacts
{
    private const int MAXIMUM_FRAMES = 30;

    public function __construct(private Problem $problem) {}

    public function text(string $key): string
    {
        $value = $this->problem->context[$key] ?? null;

        return is_scalar($value) ? (string) $value : '';
    }

    public function location(): string
    {
        $file = $this->text('file');
        $line = $this->text('line');

        return $file === '' || $line === '' ? $file : "{$file}:{$line}";
    }

    /**
     * @return list<string>
     */
    public function trace(): array
    {
        $frames = $this->problem->context['trace'] ?? [];

        if (! is_array($frames)) {
            return [];
        }

        $lines = [];

        foreach (array_slice(array_values($frames), 0, self::MAXIMUM_FRAMES) as $index => $frame) {
            if (! is_array($frame)) {
                continue;
            }

            $file = is_scalar($frame['file'] ?? null) ? (string) $frame['file'] : '';
            $source = is_scalar($frame['source'] ?? null) ? (string) $frame['source'] : '';
            $lines[] = trim("#{$index} {$file} {$source}");
        }

        return $lines;
    }
}
