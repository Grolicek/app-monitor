<?php

declare(strict_types=1);

namespace App\Core\Contracts;

use App\Models\Problem;

interface FixRunner
{
    public static function key(): string;

    /**
     * @param  array<string, mixed>  $config
     */
    public static function isConfigured(array $config): bool;

    /**
     * Start a job that opens a draft and return the address where it can be followed.
     *
     * @param  array<string, mixed>  $config
     */
    public function propose(array $config, Problem $problem): string;
}
