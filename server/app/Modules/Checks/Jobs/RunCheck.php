<?php

declare(strict_types=1);

namespace App\Modules\Checks\Jobs;

use App\Models\Check;
use App\Modules\Checks\CheckRunner;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

final class RunCheck implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public const int MAXIMUM_CONCURRENT = 10;

    private const int SLOT_SECONDS = 60;

    private const int WAIT_FOR_SLOT_SECONDS = 5;

    private const int STALE_AFTER_SECONDS = 300;

    public int $tries = 0;

    public int $timeout = 50;

    public int $uniqueFor = 600;

    public readonly int $queuedAt;

    public function __construct(public readonly int $checkId)
    {
        $this->queuedAt = now()->getTimestamp();
    }

    public function uniqueId(): string
    {
        return (string) $this->checkId;
    }

    public function handle(CheckRunner $runner): void
    {
        if (now()->getTimestamp() - $this->queuedAt > self::STALE_AFTER_SECONDS) {
            return;
        }

        Cache::funnel('checks')
            ->limit(self::MAXIMUM_CONCURRENT)
            ->releaseAfter(self::SLOT_SECONDS)
            ->block(0)
            ->then(
                fn () => $this->measure($runner),
                fn () => $this->release(self::WAIT_FOR_SLOT_SECONDS),
            );
    }

    private function measure(CheckRunner $runner): void
    {
        $check = Check::query()->with('environment.project.workspace')->whereHas('environment')->where('is_enabled', true)->find($this->checkId);

        if ($check !== null) {
            $runner->run($check);
        }
    }
}
