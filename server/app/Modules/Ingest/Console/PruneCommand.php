<?php

declare(strict_types=1);

namespace App\Modules\Ingest\Console;

use App\Core\Contracts\EventStore;
use App\Modules\Ingest\Removal\DeleteRemovedData;
use App\Modules\Ingest\Storage\BatchedDelete;
use App\Modules\Ingest\Storage\Receipts;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

final class PruneCommand extends Command
{
    protected $signature = 'monitor:prune';

    protected $description = 'Delete events, metrics and queue samples that are past their retention';

    public function handle(EventStore $store, Receipts $receipts): int
    {
        DeleteRemovedData::dispatch();

        $now = CarbonImmutable::now();
        $minuteLimit = $now->subHours((int) config('monitor.retention.minute_metric_hours'));
        $hourLimit = $now->subDays((int) config('monitor.retention.hour_metric_days'));
        $sampleLimit = $now->subDays((int) config('monitor.retention.queue_sample_days'));
        $bucketCondition = 'resolution = ? and starts_at < ?';

        $deleted = [
            'events' => $store->prune($now->subDays((int) config('monitor.retention.event_days'))),
            'minute metrics' => BatchedDelete::from('metric_buckets', $bucketCondition, ['minute', $minuteLimit->toIso8601String()]),
            'hour metrics' => BatchedDelete::from('metric_buckets', $bucketCondition, ['hour', $hourLimit->toIso8601String()]),
            'receipts' => $receipts->prune(),
            'queue samples' => BatchedDelete::from('queue_samples', 'measured_at < ?', [$sampleLimit->toIso8601String()]),
        ];

        if (config('cache.stores.'.config('cache.default').'.driver') === 'database') {
            $deleted['cache entries'] = BatchedDelete::from('cache', 'expiration < ?', [$now->getTimestamp()]);
        }

        foreach ($deleted as $name => $count) {
            $this->line("Deleted {$count} {$name}");
        }

        return self::SUCCESS;
    }
}
