<?php

declare(strict_types=1);

namespace App\Core\Contracts;

use App\Core\Data\CheckResult;

interface Check
{
    public static function key(): string;

    /**
     * @return array<string, mixed>
     */
    public static function rules(): array;

    /**
     * @param  array<string, mixed>  $config
     */
    public function run(array $config): CheckResult;
}
