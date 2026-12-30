<?php

declare(strict_types=1);

namespace Monitor\Laravel\Console;

use Illuminate\Console\Command;
use Monitor\Laravel\Beat\Beat;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: 'monitor:beat')]
final class BeatCommand extends Command
{
    protected $signature = 'monitor:beat';

    protected $description = 'Send the signs of life, the queue sizes and the list of scheduled tasks';

    public function handle(Beat $beat): int
    {
        if ($beat->run()) {
            $this->components->info('Sent to the local agent.');

            return self::SUCCESS;
        }

        $this->components->warn('Nothing was sent. Run monitor:status to see why.');

        return self::FAILURE;
    }
}
