<?php

declare(strict_types=1);

namespace Monitor\Laravel\Console;

use Illuminate\Console\Command;
use Monitor\Laravel\Settings;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: 'monitor:status')]
final class StatusCommand extends Command
{
    use PrintsDiagnoses;

    protected $signature = 'monitor:status';

    protected $description = 'Explain whether the monitoring works and what to do when it does not';

    public function handle(Settings $settings, Doctor $doctor): int
    {
        $isConnected = $this->printDiagnoses($doctor->connection($settings->url, $settings->token));
        $isRunning = $this->printDiagnoses($doctor->application());

        return $isConnected && $isRunning ? self::SUCCESS : self::FAILURE;
    }
}
