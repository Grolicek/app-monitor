<?php

declare(strict_types=1);

namespace App\Console\Demo;

use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Repeatable random numbers, so every run draws the same picture.
 */
final class DemoRandom
{
    private const int SEED = 20_260;

    private const float LARGE_MEAN = 30.0;

    private Randomizer $random;

    public function __construct()
    {
        $this->random = new Randomizer(new Mt19937(self::SEED));
    }

    public function fraction(): float
    {
        return $this->random->nextFloat();
    }

    public function between(int $lowest, int $highest): int
    {
        return $this->random->getInt($lowest, $highest);
    }

    /**
     * @template T
     *
     * @param  non-empty-list<T>  $choices
     * @return T
     */
    public function pick(array $choices): mixed
    {
        return $choices[$this->between(0, count($choices) - 1)];
    }

    public function hexadecimal(int $length): string
    {
        return $this->random->getBytesFromString('0123456789abcdef', $length);
    }

    public function normal(): float
    {
        return sqrt(-2 * log(1 - $this->fraction())) * cos(2 * M_PI * $this->fraction());
    }

    /**
     * Number of independent events in a slot that holds the given mean.
     */
    public function poisson(float $mean): int
    {
        if ($mean <= 0) {
            return 0;
        }

        if ($mean > self::LARGE_MEAN) {
            return max(0, (int) round($mean + sqrt($mean) * $this->normal()));
        }

        $limit = exp(-$mean);
        $product = $this->fraction();
        $count = 0;

        while ($product > $limit) {
            $product *= $this->fraction();
            $count++;
        }

        return $count;
    }
}
