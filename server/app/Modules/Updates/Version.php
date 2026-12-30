<?php

declare(strict_types=1);

namespace App\Modules\Updates;

/**
 * A version of semantic versioning. Build metadata is accepted and does not count.
 */
final readonly class Version
{
    private const string NUMBER = '(0|[1-9]\d{0,8})';

    private const string IDENTIFIER = '(?:0|[1-9]\d*|\d*[A-Za-z-][0-9A-Za-z-]*)';

    private const int LONGEST = 64;

    /**
     * @param  array{int, int, int}  $numbers
     * @param  list<string>  $preRelease
     */
    private function __construct(public string $text, private array $numbers, private array $preRelease) {}

    public static function parse(string $text): ?self
    {
        $pattern = '/^'.self::NUMBER.'\.'.self::NUMBER.'\.'.self::NUMBER
            .'(?:-('.self::IDENTIFIER.'(?:\.'.self::IDENTIFIER.')*))?(?:\+[0-9A-Za-z-]+(?:\.[0-9A-Za-z-]+)*)?$/D';

        if (strlen($text) > self::LONGEST || preg_match($pattern, $text, $parts) !== 1) {
            return null;
        }

        return new self($text, [(int) $parts[1], (int) $parts[2], (int) $parts[3]], ($parts[4] ?? '') === '' ? [] : explode('.', $parts[4]));
    }

    /**
     * The version of this build, or null for one that was never released.
     */
    public static function running(): ?self
    {
        return self::parse(ltrim((string) config('monitor.version'), 'v'));
    }

    public function isPreRelease(): bool
    {
        return $this->preRelease !== [];
    }

    public function isNewerThan(self $other): bool
    {
        $order = $this->numbers <=> $other->numbers;

        return ($order === 0 ? $this->comparePreRelease($other) : $order) > 0;
    }

    private function comparePreRelease(self $other): int
    {
        if ($this->preRelease === [] || $other->preRelease === []) {
            return ($this->preRelease === []) <=> ($other->preRelease === []);
        }

        foreach ($this->preRelease as $position => $identifier) {
            if (! isset($other->preRelease[$position])) {
                return 1;
            }

            $order = $this->compareIdentifiers($identifier, $other->preRelease[$position]);

            if ($order !== 0) {
                return $order;
            }
        }

        return count($this->preRelease) <=> count($other->preRelease);
    }

    private function compareIdentifiers(string $left, string $right): int
    {
        return match ([ctype_digit($left), ctype_digit($right)]) {
            [true, true] => [strlen($left), $left] <=> [strlen($right), $right],
            [true, false] => -1,
            [false, true] => 1,
            default => strcmp($left, $right),
        };
    }
}
