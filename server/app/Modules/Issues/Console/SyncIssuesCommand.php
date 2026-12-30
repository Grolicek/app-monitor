<?php

declare(strict_types=1);

namespace App\Modules\Issues\Console;

use App\Models\IssueConnection;
use App\Modules\Issues\Jobs\SyncIssues;
use Illuminate\Console\Command;

final class SyncIssuesCommand extends Command
{
    protected $signature = 'issues:sync';

    protected $description = 'Read from the trackers which issues are open';

    public function handle(): int
    {
        IssueConnection::query()
            ->where('is_enabled', true)
            ->orderBy('id')
            ->each(function (IssueConnection $connection): void {
                SyncIssues::dispatch($connection->id);
            });

        return self::SUCCESS;
    }
}
