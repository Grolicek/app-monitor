<?php

declare(strict_types=1);

namespace App\Modules\Export\Console;

use App\Core\Contracts\Exporter;
use App\Core\ModuleRegistry;
use App\Models\Export;
use App\Modules\Export\Jobs\PushSummary;
use Illuminate\Console\Command;
use Throwable;

final class SummarizeExportsCommand extends Command
{
    protected $signature = 'exports:summarize';

    protected $description = 'Prepare the summary of every active export';

    public function handle(ModuleRegistry $modules): int
    {
        $hasFailed = false;
        $exports = Export::query()
            ->with('workspace')
            ->select(['id', 'workspace_id', 'type', 'config'])
            ->where('is_enabled', true)
            ->orderBy('id')
            ->get();

        foreach ($exports as $export) {
            try {
                $summary = $modules->get(Exporter::class, $export->type)->summarize($export);
                $export->update(['summary' => $summary, 'summarized_at' => now()]);
            } catch (Throwable $exception) {
                report($exception);
                $hasFailed = true;

                continue;
            }

            if (filled($export->config['pushHost'] ?? null) && ! $export->workspace->isDemo()) {
                PushSummary::dispatch($export->id);
            }
        }

        return $hasFailed ? self::FAILURE : self::SUCCESS;
    }
}
