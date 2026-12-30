<?php

declare(strict_types=1);

namespace Monitor\Laravel\Console;

final readonly class EnvironmentFile
{
    public function __construct(private string $path) {}

    public function exists(): bool
    {
        return is_file($this->path);
    }

    /**
     * Add missing keys and fill empty ones. A value that somebody already set stays.
     *
     * @param  array<string, string>  $values
     */
    public function fill(array $values): void
    {
        $content = (string) file_get_contents($this->path);
        $lineBreak = str_contains($content, "\r\n") ? "\r\n" : "\n";
        $missing = [];

        foreach ($values as $key => $value) {
            $line = "{$key}=".$this->quoted($value);
            $pattern = '/^'.preg_quote($key, '/').'=[ \t]*(?=\r?$)/m';

            if (preg_match('/^'.preg_quote($key, '/').'=/m', $content) !== 1) {
                $missing[] = $line;
            } elseif ($value !== '') {
                $content = (string) preg_replace_callback($pattern, static fn (): string => $line, $content, 1);
            }
        }

        if ($missing !== []) {
            $content = rtrim($content).$lineBreak.$lineBreak.implode($lineBreak, $missing).$lineBreak;
        }

        file_put_contents($this->path, $content, LOCK_EX);
    }

    private function quoted(string $value): string
    {
        if (preg_match('/^[\w.:\/|@%+=-]*$/', $value) === 1) {
            return $value;
        }

        return '"'.addcslashes($value, '"\\$').'"';
    }
}
