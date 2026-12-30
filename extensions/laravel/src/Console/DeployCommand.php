<?php

declare(strict_types=1);

namespace Monitor\Laravel\Console;

use Illuminate\Console\Command;
use Monitor\Laravel\Beat\ScheduleList;
use Monitor\Laravel\Recording\Recorder;
use Monitor\Laravel\Server\ServerAnswer;
use Monitor\Laravel\Server\ServerClient;
use Monitor\Laravel\Settings;
use Monitor\Laravel\Support\Moment;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: 'monitor:deploy')]
final class DeployCommand extends Command
{
    protected $signature = 'monitor:deploy
        {release? : The version that was deployed, MONITOR_RELEASE by default}
        {--ref= : The git commit or tag}
        {--name= : A name for people}
        {--url= : A page about the release}';

    protected $description = 'Report a release to the monitor';

    /**
     * A deployment never fails because of its monitoring, so the exit code is always zero.
     */
    public function handle(Settings $settings, ServerClient $server, Recorder $recorder, ScheduleList $schedule): int
    {
        if ($settings->token === '' || $settings->url === '') {
            $this->components->warn('Set MONITOR_URL and MONITOR_TOKEN first.');

            return self::SUCCESS;
        }

        $release = (string) ($this->argument('release') ?? $settings->release);

        if ($release === '') {
            $this->components->warn('Name the release, for example: php artisan monitor:deploy v1.2.0');

            return self::SUCCESS;
        }

        $answer = $server->announce($settings->url, $settings->token, [
            'timestamp' => Moment::now(),
            'deploy' => $release,
            'ref' => $this->text('ref'),
            'name' => $this->text('name'),
            'url' => $this->text('url'),
        ]);
        $recorder->sendNow([[...$schedule->record(), 'sentAt' => Moment::now()]]);

        if ($answer === ServerAnswer::Accepted) {
            $this->components->info("The monitor knows about release {$release}.");
        } else {
            $this->components->warn($answer->explanation());
        }

        return self::SUCCESS;
    }

    private function text(string $option): ?string
    {
        $value = $this->option($option);

        return is_string($value) && $value !== '' ? $value : null;
    }
}
