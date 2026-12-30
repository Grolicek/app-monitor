<?php

declare(strict_types=1);

namespace App\Modules\Problems\Console;

use App\Models\Environment;
use App\Modules\Problems\Evaluation\EnvironmentEvaluator;
use App\Modules\Problems\Notifications\DeliveryPlanner;
use App\Modules\Problems\Notifications\DigestPlanner;
use Illuminate\Console\Command;
use Illuminate\Contracts\Cache\Factory;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Log;
use LogicException;

/**
 * The environments that waited longest come first, so a slow round never leaves the same ones out twice.
 */
final class EvaluateProblemsCommand extends Command
{
    private const string LOCK = 'problems:evaluate';

    private const int LOCK_SECONDS = 180;

    private const int BUDGET_SECONDS = 50;

    private const int CHUNK = 50;

    protected $signature = 'problems:evaluate';

    protected $description = 'Look for problems in every environment and send what is due';

    public function handle(Factory $cache, EnvironmentEvaluator $evaluator, DigestPlanner $digests, DeliveryPlanner $deliveries): int
    {
        $store = $cache->store()->getStore();

        if (! $store instanceof LockProvider) {
            throw new LogicException('The cache store must support locks.');
        }

        $lock = $store->lock(self::LOCK, self::LOCK_SECONDS);

        if (! $lock->get()) {
            $this->components->info('Another evaluation is running.');

            return self::SUCCESS;
        }

        try {
            $this->evaluateAll($evaluator);
            rescue(fn () => $digests->plan());
            rescue(fn () => $deliveries->requeueLost());
        } finally {
            $lock->release();
        }

        return self::SUCCESS;
    }

    private function evaluateAll(EnvironmentEvaluator $evaluator): void
    {
        $startedAt = hrtime(true);

        $ids = Environment::query()
            ->whereHas('project.workspace', fn (Builder $workspace) => $workspace->withoutDemo())
            ->leftJoin('evaluation_states', 'evaluation_states.environment_id', '=', 'environments.id')
            ->orderByRaw('evaluation_states.evaluated_at asc nulls first')
            ->orderBy('environments.id')
            ->pluck('environments.id');

        foreach ($ids->chunk(self::CHUNK) as $chunk) {
            $environments = Environment::query()->with('project.workspace')->findMany($chunk)->keyBy('id');

            foreach ($chunk as $id) {
                if ((hrtime(true) - $startedAt) / 1e9 > self::BUDGET_SECONDS) {
                    Log::warning('The evaluation ran out of time. The remaining environments come first in the next round.');

                    return;
                }

                $environment = $environments->get($id);

                if ($environment !== null) {
                    rescue(fn () => $evaluator->evaluate($environment));
                }
            }
        }
    }
}
