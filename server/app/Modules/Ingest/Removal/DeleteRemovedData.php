<?php

declare(strict_types=1);

namespace App\Modules\Ingest\Removal;

use App\Models\Environment;
use App\Models\Project;
use App\Modules\Ingest\Storage\BatchedDelete;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;

/**
 * Deletes everything that was removed, in small batches and in turns, so other jobs run in between.
 */
final class DeleteRemovedData implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public const int SECONDS_PER_TURN = 30;

    private const int SECONDS_BETWEEN_TURNS = 1;

    private const array LARGE_TABLES = ['events', 'metric_buckets'];

    public int $tries = 0;

    public int $maxExceptions = 5;

    public int $timeout = 80;

    public int $uniqueFor = 3600;

    /**
     * @return list<object>
     */
    public function middleware(): array
    {
        return [(new WithoutOverlapping('removal'))->releaseAfter(self::SECONDS_PER_TURN)->expireAfter(2 * $this->timeout)];
    }

    public function handle(int $secondsPerTurn = self::SECONDS_PER_TURN): void
    {
        $deadline = hrtime(true) + $secondsPerTurn * 1_000_000_000;

        foreach (Environment::onlyTrashed()->orderBy('id')->lazyById(50) as $environment) {
            if (! $this->emptied($environment, $deadline)) {
                $this->release(self::SECONDS_BETWEEN_TURNS);

                return;
            }

            $environment->forceDelete();
        }

        Project::onlyTrashed()
            ->whereDoesntHave('environments', fn ($environments) => $environments->withTrashed())
            ->get()
            ->each(fn (Project $project) => $project->forceDelete());
    }

    private function emptied(Environment $environment, int $deadline): bool
    {
        foreach (self::LARGE_TABLES as $table) {
            if (! BatchedDelete::until($deadline, $table, 'environment_id = ?', [$environment->id])) {
                return false;
            }
        }

        return true;
    }
}
