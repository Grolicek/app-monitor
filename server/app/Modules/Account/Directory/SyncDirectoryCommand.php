<?php

declare(strict_types=1);

namespace App\Modules\Account\Directory;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

final class SyncDirectoryCommand extends Command
{
    protected $signature = 'monitor:directory-sync';

    protected $description = 'Update the people of the directory and block those who left it';

    public function handle(DirectorySync $sync, DirectorySettings $settings): int
    {
        if (! $settings->isEnabled) {
            $this->components->info('The directory is turned off.');

            return self::SUCCESS;
        }

        try {
            $counts = $sync->run();
        } catch (DirectoryException $exception) {
            Log::error('The people of the directory were not updated', ['reason' => $exception->getMessage(), 'cause' => $exception->getPrevious()?->getMessage()]);
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->components->info("Updated: {$counts['updated']}, blocked: {$counts['blocked']}.");

        return self::SUCCESS;
    }
}
