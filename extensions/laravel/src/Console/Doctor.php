<?php

declare(strict_types=1);

namespace Monitor\Laravel\Console;

use Illuminate\Contracts\Cache\Repository as Cache;
use Laravel\Nightwatch\NightwatchServiceProvider;
use Monitor\Laravel\Beat\Beat;
use Monitor\Laravel\Beat\KnownQueues;
use Monitor\Laravel\Sending\LocalSocket;
use Monitor\Laravel\Server\ServerAnswer;
use Monitor\Laravel\Server\ServerClient;
use Monitor\Laravel\Settings;
use Throwable;

final readonly class Doctor
{
    private const int LONGEST_PAUSE_SECONDS = 180;

    public function __construct(
        private Settings $settings,
        private ServerClient $server,
        private Cache $cache,
        private KnownQueues $queues,
    ) {}

    /**
     * @return iterable<Diagnosis>
     */
    public function connection(string $url, #[\SensitiveParameter] string $token): iterable
    {
        if ($url === '' || $token === '') {
            yield new Diagnosis('Settings', false, 'MONITOR_URL and MONITOR_TOKEN are needed. While the token is empty, nothing is recorded.');

            return;
        }

        $answer = $this->server->checkToken($url, $token);
        yield new Diagnosis('Monitor', $answer === ServerAnswer::Accepted, $answer->explanation());

        $address = $this->settings->socketAddress;
        $isAlive = (new LocalSocket($address, $token, $this->settings->socketTimeout, ''))->isAlive();
        yield new Diagnosis('Local agent', $isAlive, $isAlive
            ? "The agent listens on {$address}."
            : "Nothing answers on {$address}. Start the agent on this host, or set MONITOR_SOCKET when it runs elsewhere.");
    }

    /**
     * @return iterable<Diagnosis>
     */
    public function application(): iterable
    {
        if ($this->settings->token !== '' && ! $this->settings->isEnabled) {
            yield new Diagnosis('Settings', false, 'MONITOR_ENABLED turns the recording off.');
        }

        yield $this->scheduler();
        yield $this->workers();

        if (class_exists(NightwatchServiceProvider::class) && config('nightwatch.enabled') !== false) {
            yield new Diagnosis('Other packages', false, 'The package laravel/nightwatch is installed too. It may record everything twice, so set NIGHTWATCH_ENABLED=false or remove it.', isRequired: false);
        }
    }

    private function scheduler(): Diagnosis
    {
        try {
            $ranAt = $this->cache->get(Beat::RAN_AT_KEY);
        } catch (Throwable) {
            return new Diagnosis('Scheduler', false, 'The cache does not answer, so the last run is unknown.');
        }

        if (! is_numeric($ranAt)) {
            return new Diagnosis('Scheduler', false, 'The scheduler has not run yet. Cron has to call php artisan schedule:run every minute.');
        }

        $pause = max(0, time() - (int) $ranAt);

        return new Diagnosis('Scheduler', $pause <= self::LONGEST_PAUSE_SECONDS, "The scheduler ran {$pause} seconds ago.");
    }

    private function workers(): Diagnosis
    {
        $served = [];

        foreach ($this->queues->all() as $target) {
            if ($target->hasWorker) {
                $served[] = $target->key();
            }
        }

        return $served === []
            ? new Diagnosis('Queues', true, 'No worker was seen yet. Workers are found after they start, or can be listed in MONITOR_QUEUES.')
            : new Diagnosis('Queues', true, 'Watched queues: '.implode(', ', $served).'.');
    }
}
