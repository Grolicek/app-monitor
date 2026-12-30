<?php

declare(strict_types=1);

namespace App\Http\Api\Support;

use App\Models\Environment;
use App\Modules\Ingest\Security\EnvironmentDirectory;
use App\Modules\Ingest\Storage\BatchedDelete;

final readonly class EnvironmentRemover
{
    public function __construct(private EnvironmentDirectory $directory) {}

    /**
     * Stop the intake first, then delete the large tables in small batches before the record itself.
     */
    public function remove(Environment $environment): void
    {
        set_time_limit(0);

        $this->directory->forget($environment);
        $environment->update(AccessToken::generate()->columns());

        BatchedDelete::from('events', 'environment_id = ?', [$environment->id]);
        BatchedDelete::from('metric_buckets', 'environment_id = ?', [$environment->id]);

        $environment->delete();
        $this->directory->forget($environment);
    }
}
