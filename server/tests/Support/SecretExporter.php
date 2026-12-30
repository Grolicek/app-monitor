<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Core\Contracts\Exporter;
use App\Models\Export;

final class SecretExporter implements Exporter
{
    public static function key(): string
    {
        return 'secret';
    }

    public static function rules(): array
    {
        return [
            'pushHost' => ['required', 'string'],
            'pushPort' => ['required', 'integer'],
            'pushPassword' => ['required', 'string'],
        ];
    }

    public function summarize(Export $export): array
    {
        return [];
    }

    public function push(Export $export, array $summary): void {}
}
