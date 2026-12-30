<?php

declare(strict_types=1);

namespace App\Modules\System\Status;

use App\Core\Enums\ServiceStatus;
use App\Http\Api\Support\Format;
use App\Models\User;
use App\Models\Workspace;
use App\Modules\Account\Directory\DirectoryTest;
use App\Modules\Account\Support\MailDelivery;
use App\Modules\Live\Hub;
use App\Modules\Mail\CertificateWatch;
use App\Modules\SelfCheck\DatabaseProbe;
use App\Modules\SelfCheck\SchedulerPulse;
use App\Modules\SelfCheck\WaitingJobs;
use App\Modules\Updates\UpdateHealth;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\DB;

/**
 * What an administrator wants to know about the server itself.
 */
final readonly class SystemStatus
{
    private const int DIRECTORY_CACHE_SECONDS = 60;

    private const int FEW_FREE_BYTES = 50_000_000;

    private const int EXACT_COUNT_BELOW = 100_000;

    private const int RECENT_FAILURE_HOURS = 24;

    public function __construct(
        private DatabaseProbe $database,
        private WaitingJobs $jobs,
        private SchedulerPulse $scheduler,
        private Hub $hub,
        private CertificateWatch $mailCertificate,
        private DirectoryTest $directory,
        private Repository $cache,
        private UpdateHealth $updates,
    ) {}

    /** @return array<string, mixed> */
    public function report(): array
    {
        return [
            'version' => (string) config('monitor.version'),
            'startedChecks' => [
                $this->ofDatabase(),
                $this->ofQueue(),
                $this->ofFailedJobs(),
                $this->ofScheduler(),
                $this->ofLivePages(),
                $this->ofMail(),
                $this->ofDirectory(),
                $this->ofStorage(),
                $this->check('updates', ...$this->updates->read()),
            ],
            'facts' => $this->facts(),
        ];
    }

    /** @return array<string, mixed> */
    private function ofDatabase(): array
    {
        $milliseconds = $this->database->answerTime();

        return $this->check('database', $milliseconds === null ? ServiceStatus::Critical : ServiceStatus::Ok, $milliseconds === null ? null : "{$milliseconds} ms");
    }

    /** @return array<string, mixed> */
    private function ofQueue(): array
    {
        $since = $this->jobs->oldestDueSince();
        $seconds = $since === null ? 0 : max(0, CarbonImmutable::now()->getTimestamp() - $since->getTimestamp());

        return $this->check('queue', $this->jobs->isLate($since) ? ServiceStatus::Critical : ServiceStatus::Ok, "{$seconds} s", $since);
    }

    /** @return array<string, mixed> */
    private function ofFailedJobs(): array
    {
        $failed = DB::table((string) config('queue.failed.table'))->selectRaw('count(*) as total, max(failed_at) as last')->first();
        $last = $failed?->last === null ? null : CarbonImmutable::parse($failed->last, 'UTC');
        $isRecent = $last?->isAfter(CarbonImmutable::now()->subHours(self::RECENT_FAILURE_HOURS)) ?? false;

        return $this->check('failedJobs', $isRecent ? ServiceStatus::Warning : ServiceStatus::Ok, (string) ($failed->total ?? 0), $last);
    }

    /** @return array<string, mixed> */
    private function ofScheduler(): array
    {
        return $this->check('scheduler', $this->scheduler->isLate() ? ServiceStatus::Critical : ServiceStatus::Ok, null, $this->scheduler->lastBeat());
    }

    /** @return array<string, mixed> */
    private function ofLivePages(): array
    {
        return $this->check('live', match (true) {
            ! $this->hub->isConfigured() => ServiceStatus::Unknown,
            $this->hub->isReady() => ServiceStatus::Ok,
            default => ServiceStatus::Warning,
        });
    }

    /** @return array<string, mixed> */
    private function ofMail(): array
    {
        if (! MailDelivery::isConfigured()) {
            return $this->check('mail', ServiceStatus::Unknown);
        }

        $expiresAt = $this->mailCertificate->isUsed() ? $this->mailCertificate->expiresAt() : null;
        $needsAttention = $this->mailCertificate->isUsed() && $this->mailCertificate->needsAttention($expiresAt);

        return $this->check('mail', $needsAttention ? ServiceStatus::Warning : ServiceStatus::Ok, (string) config('mail.default'), $expiresAt);
    }

    /**
     * A slow or dead directory costs one reader a few seconds, and everybody else reads the remembered answer.
     *
     * @return array<string, mixed>
     */
    private function ofDirectory(): array
    {
        $config = (array) config('monitor.directory');

        if (! $config['is_enabled']) {
            return $this->check('directory', ServiceStatus::Unknown);
        }

        $key = 'system:directory:'.hash_hmac('sha256', serialize($config), (string) config('app.key'));
        $answer = $this->cache->remember($key, self::DIRECTORY_CACHE_SECONDS, function () use ($config): array {
            $outcome = $this->directory->run($config, null);

            return ['isOk' => $outcome->isOk, 'message' => $outcome->message, 'at' => CarbonImmutable::now()->getTimestamp()];
        });

        return $this->check(
            'directory',
            $answer['isOk'] ? ServiceStatus::Ok : ServiceStatus::Critical,
            $answer['message'],
            CarbonImmutable::createFromTimestampUTC($answer['at']),
        );
    }

    /** @return array<string, mixed> */
    private function ofStorage(): array
    {
        $folder = storage_path('framework');
        $freeBytes = @disk_free_space($folder);

        return $this->check('storage', match (true) {
            ! is_writable($folder) => ServiceStatus::Critical,
            $freeBytes !== false && $freeBytes < self::FEW_FREE_BYTES => ServiceStatus::Warning,
            default => ServiceStatus::Ok,
        }, $freeBytes === false ? null : round($freeBytes / 1_000_000).' MB');
    }

    /** @return list<array{key: string, value: string|int}> */
    private function facts(): array
    {
        $facts = [
            'phpVersion' => PHP_VERSION,
            'databaseVersion' => (string) DB::scalar('show server_version'),
            'databaseBytes' => (int) DB::scalar('select pg_database_size(current_database())'),
            'events' => $this->events(),
            'users' => User::query()->count(),
            'workspaces' => Workspace::query()->count(),
            'url' => (string) config('app.url'),
        ];

        return array_map(fn (string $key): array => ['key' => $key, 'value' => $facts[$key]], array_keys($facts));
    }

    /**
     * Counting millions of rows takes seconds, so a large table answers with the estimate of the database.
     */
    private function events(): int
    {
        $estimate = (int) DB::scalar("select reltuples::bigint from pg_class where oid = 'events'::regclass");

        return $estimate < self::EXACT_COUNT_BELOW ? DB::table('events')->count() : $estimate;
    }

    /** @return array{key: string, status: string, value: string|null, at: string|null} */
    private function check(string $key, ServiceStatus $status, ?string $value = null, ?CarbonInterface $at = null): array
    {
        return ['key' => $key, 'status' => $status->value, 'value' => $value, 'at' => Format::time($at)];
    }
}
