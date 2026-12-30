<?php

declare(strict_types=1);

namespace App\Modules\Live;

/**
 * Lets each part of a place speak once in a second. Small files keep the moments, because the processes of a role share
 * nothing else that is as cheap. The browser reads once more after the window, which covers everything held back in it.
 */
final readonly class PublishWindow
{
    public const float SECONDS = 1.0;

    public function __construct(private string $folder) {}

    /**
     * @param  list<string>  $parts
     * @return list<string> The parts that may speak now.
     */
    public function claim(string $place, array $parts): array
    {
        $now = microtime(true);

        return $this->change($place, $parts, static function (array $moments) use ($parts, $now): array {
            $free = array_values(array_filter(
                $parts,
                static fn (string $part): bool => abs($now - (float) ($moments[$part] ?? 0)) >= self::SECONDS,
            ));

            return [[...$moments, ...array_fill_keys($free, $now)], $free];
        });
    }

    /**
     * Gives back a claim whose signal did not leave, so the next change speaks at once.
     *
     * @param  list<string>  $parts
     */
    public function release(string $place, array $parts): void
    {
        $this->change($place, $parts, static fn (array $moments): array => [array_diff_key($moments, array_flip($parts)), $parts]);
    }

    /**
     * Without a usable folder everything may speak.
     *
     * @param  list<string>  $parts
     * @param  callable(array<string, float>): array{array<string, float>, list<string>}  $change
     * @return list<string>
     */
    private function change(string $place, array $parts, callable $change): array
    {
        $file = @fopen("{$this->folder}/{$place}.json", 'c+');

        if ($file === false) {
            return $parts;
        }

        try {
            flock($file, LOCK_EX);
            $moments = json_decode((string) stream_get_contents($file), true);
            [$moments, $answer] = $change(is_array($moments) ? $moments : []);

            if ($answer !== []) {
                ftruncate($file, 0);
                rewind($file);
                fwrite($file, (string) json_encode((object) $moments));
            }

            return $answer;
        } finally {
            fclose($file);
        }
    }
}
