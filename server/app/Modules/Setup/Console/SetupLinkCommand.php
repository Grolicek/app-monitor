<?php

declare(strict_types=1);

namespace App\Modules\Setup\Console;

use App\Modules\Account\Actions\InstallFirstWorkspace;
use App\Modules\Setup\SetupCode;
use Illuminate\Console\Command;

final class SetupLinkCommand extends Command
{
    protected $signature = 'monitor:setup-link';

    protected $description = 'Print the link that opens the setup of a new server';

    public function handle(InstallFirstWorkspace $installer, SetupCode $code): int
    {
        if (! $installer->isRequired()) {
            $this->components->error('The setup is finished, because an account already exists.');

            return self::FAILURE;
        }

        $this->line(rtrim((string) config('app.url'), '/').'/setup#code='.$code->issue());

        return self::SUCCESS;
    }
}
