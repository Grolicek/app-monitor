<?php

declare(strict_types=1);

namespace App\Modules\SelfCheck\Console;

use App\Core\Http\SafeAddress;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

/**
 * Tells an outside service every minute that the monitor lives. That service raises the alarm when the calls stop.
 */
final class PingWatchdogCommand extends Command
{
    private const int CONNECT_SECONDS = 3;

    private const int TIMEOUT_SECONDS = 5;

    protected $signature = 'monitor:watchdog';

    protected $description = 'Call the outside heartbeat service once';

    public function handle(SafeAddress $addresses): int
    {
        $url = (string) config('monitor.watchdog_url');

        if ($url === '') {
            $this->components->info('MONITOR_WATCHDOG_URL is not set, so there is nothing to call.');

            return self::SUCCESS;
        }

        $reason = $this->reasonOfFailure($addresses, $url);

        if ($reason === null) {
            return self::SUCCESS;
        }

        Log::warning('The outside heartbeat service could not be called.', ['reason' => $reason]);
        $this->components->error($reason);

        return self::FAILURE;
    }

    /**
     * The address often holds a secret, so it stays out of every message.
     */
    private function reasonOfFailure(SafeAddress $addresses, string $url): ?string
    {
        try {
            $response = $addresses->client($url)
                ->withUserAgent('monitor')
                ->connectTimeout(self::CONNECT_SECONDS)
                ->timeout(self::TIMEOUT_SECONDS)
                ->get($url);
        } catch (InvalidArgumentException $exception) {
            return $exception->getMessage();
        } catch (ConnectionException|RequestException) {
            return 'No answer arrived in time.';
        }

        return $response->successful() ? null : "The service answered with status {$response->status()}.";
    }
}
