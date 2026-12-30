<?php

declare(strict_types=1);

namespace App\Core\Contracts;

use App\Models\Export;

interface Exporter
{
    public static function key(): string;

    /**
     * @return array<string, mixed>
     */
    public static function rules(): array;

    /**
     * Build the prepared summary that a read or a push delivers.
     *
     * @return array<string, mixed>
     */
    public function summarize(Export $export): array;

    /**
     * @param  array<string, mixed>  $summary
     */
    public function push(Export $export, array $summary): void;
}
