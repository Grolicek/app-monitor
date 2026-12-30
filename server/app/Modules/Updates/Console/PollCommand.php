<?php

declare(strict_types=1);

namespace App\Modules\Updates\Console;

use App\Modules\Updates\UpdateDesk;
use Illuminate\Console\Command;
use Symfony\Component\Console\Output\OutputInterface;

final class PollCommand extends Command
{
    private const array ENGINES = ['quadlet', 'compose'];

    private const string UPDATER_VERSION = '/^[0-9A-Za-z][0-9A-Za-z.+_-]{0,63}$/D';

    protected $signature = 'monitor:update:poll
        {--engine= : quadlet or compose}
        {--updater-version= : Version of the updater itself}';

    protected $description = 'Tell the updater of the host what to do, as JSON';

    public function handle(UpdateDesk $desk): int
    {
        $engine = (string) $this->option('engine');
        $version = (string) $this->option('updater-version');

        if (! in_array($engine, self::ENGINES, true) || preg_match(self::UPDATER_VERSION, $version) !== 1) {
            $this->output->getErrorStyle()->writeln('Give --engine as quadlet or compose, and --updater-version.');

            return self::INVALID;
        }

        $answer = json_encode($desk->poll($engine, $version), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        $this->output->writeln($answer, OutputInterface::OUTPUT_RAW);

        return self::SUCCESS;
    }
}
