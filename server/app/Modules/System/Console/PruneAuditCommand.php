<?php

declare(strict_types=1);

namespace App\Modules\System\Console;

use App\Models\AuditEntry;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

final class PruneAuditCommand extends Command
{
    private const int KEPT_DAYS = 400;

    protected $signature = 'monitor:prune-audit';

    protected $description = 'Delete audit entries that are older than 400 days';

    public function handle(): int
    {
        $count = AuditEntry::query()->where('created_at', '<', CarbonImmutable::now()->subDays(self::KEPT_DAYS))->delete();
        $this->line("Deleted {$count} audit entries");

        return self::SUCCESS;
    }
}
