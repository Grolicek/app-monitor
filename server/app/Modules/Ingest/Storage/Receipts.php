<?php

declare(strict_types=1);

namespace App\Modules\Ingest\Storage;

use App\Models\Environment;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Remembers the batches that were stored. The caller stores the receipt and the batch in one transaction, so a repeat
 * waits for the end of the first try and counts as new when that try failed.
 */
final class Receipts
{
    private const int REPEAT_WINDOW_SECONDS = 600;

    public function add(Environment $environment, string $content): bool
    {
        $now = CarbonImmutable::now();
        $added = DB::select(
            'insert into ingest_receipts (environment_id, content_hash, received_at) values (?, ?, ?)
             on conflict (environment_id, content_hash) do update set received_at = excluded.received_at
             where ingest_receipts.received_at <= ?
             returning 1',
            [
                $environment->id,
                hash('xxh128', $content),
                $now->toIso8601String(),
                $now->subSeconds(self::REPEAT_WINDOW_SECONDS)->toIso8601String(),
            ],
        );

        return $added !== [];
    }

    public function prune(): int
    {
        $threshold = CarbonImmutable::now()->subSeconds(self::REPEAT_WINDOW_SECONDS);

        return BatchedDelete::from('ingest_receipts', 'received_at < ?', [$threshold->toIso8601String()]);
    }
}
