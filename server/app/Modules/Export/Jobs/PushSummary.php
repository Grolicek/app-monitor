<?php

declare(strict_types=1);

namespace App\Modules\Export\Jobs;

use App\Core\Contracts\Exporter;
use App\Core\ModuleRegistry;
use App\Models\Export;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

final class PushSummary implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 30;

    public int $uniqueFor = 120;

    public function __construct(public readonly int $exportId) {}

    public function uniqueId(): string
    {
        return (string) $this->exportId;
    }

    public function handle(ModuleRegistry $modules): void
    {
        $export = Export::query()->where('is_enabled', true)->find($this->exportId);

        if ($export === null || $export->summary === null) {
            return;
        }

        try {
            $modules->get(Exporter::class, $export->type)->push($export, $export->summary);
        } catch (Throwable $exception) {
            Log::warning('A summary could not be pushed.', [
                'export' => $export->id,
                'reason' => $exception->getMessage(),
            ]);
        }
    }
}
