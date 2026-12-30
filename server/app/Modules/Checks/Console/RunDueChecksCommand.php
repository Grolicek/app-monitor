<?php

declare(strict_types=1);

namespace App\Modules\Checks\Console;

use App\Models\Check;
use App\Modules\Checks\Jobs\RunCheck;
use Illuminate\Console\Command;

final class RunDueChecksCommand extends Command
{
    protected $signature = 'checks:run';

    protected $description = 'Queue every active check whose interval has passed';

    public function handle(): int
    {
        $thisMinute = now()->startOfMinute();

        Check::query()
            ->select('id')
            ->where('is_enabled', true)
            ->whereRaw(
                "(last_run_at is null or date_trunc('minute', last_run_at) + interval_seconds * interval '1 second' <= ?)",
                [$thisMinute->toIso8601String()],
            )
            ->eachById(function (Check $check): void {
                RunCheck::dispatch($check->id);
            }, 500);

        return self::SUCCESS;
    }
}
