<?php

declare(strict_types=1);

namespace Monitor\Laravel\Console;

use Illuminate\Console\Command;
use Monitor\Laravel\Settings;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: 'monitor:install')]
final class InstallCommand extends Command
{
    use PrintsDiagnoses;

    protected $signature = 'monitor:install';

    protected $description = 'Connect this application to the monitor and prove the connection';

    public function handle(Settings $settings, Doctor $doctor): int
    {
        $url = $settings->url !== '' ? $settings->url : $this->askFor('The address of the monitor', isSecret: false);
        $token = $settings->token !== '' ? $settings->token : $this->askFor('The token of this environment', isSecret: true);

        $this->fill($this->laravel->environmentFile(), ['MONITOR_URL' => $url, 'MONITOR_TOKEN' => $token]);
        $this->fill('.env.example', ['MONITOR_URL' => '', 'MONITOR_TOKEN' => '']);
        $this->callSilently('vendor:publish', ['--tag' => 'monitor-config']);
        $this->components->info('The settings are in .env and config/monitor.php.');

        if ($this->laravel->configurationIsCached()) {
            $this->components->warn('The configuration is cached. Run php artisan config:cache again.');
        }

        if (! $this->printDiagnoses($doctor->connection($url, $token))) {
            return self::FAILURE;
        }

        $this->components->info('The application is connected.');

        return self::SUCCESS;
    }

    private function askFor(string $question, bool $isSecret): string
    {
        if (! $this->input->isInteractive()) {
            return '';
        }

        $answer = $isSecret ? $this->secret($question) : $this->ask($question);

        return is_string($answer) ? trim($answer) : '';
    }

    /**
     * @param  array<string, string>  $values
     */
    private function fill(string $name, array $values): void
    {
        $file = new EnvironmentFile($this->laravel->environmentPath().DIRECTORY_SEPARATOR.$name);

        if ($file->exists()) {
            $file->fill($values);
        }
    }
}
