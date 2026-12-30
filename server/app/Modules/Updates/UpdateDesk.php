<?php

declare(strict_types=1);

namespace App\Modules\Updates;

use App\Models\UpdateRun;
use App\Models\UpdateStatus;
use App\Models\User;
use App\Modules\System\Audit\AuditLog;
use App\Modules\Updates\Enums\RunStatus;
use App\Modules\Updates\Enums\RunTrigger;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Takes the wishes of people and of the schedule, and tells the updater what to do. Every change locks the one row of
 * the status first, so two of them never happen at once.
 */
final class UpdateDesk
{
    private const int CONNECTED_MINUTES = 5;

    private const int ABANDONED_MINUTES = 30;

    private const int CHECK_EVERY_HOURS = 6;

    /** An answer to the updater can get lost, so an order without any report is given again. */
    private const int REPEAT_ORDER_MINUTES = 2;

    public function status(): UpdateStatus
    {
        return UpdateStatus::query()->sole();
    }

    public function isConnected(UpdateStatus $status): bool
    {
        return $status->seen_at?->isAfter(CarbonImmutable::now()->subMinutes(self::CONNECTED_MINUTES)) ?? false;
    }

    /**
     * The version on offer. A pre release is never one, and neither is a version that is not newer.
     */
    public function offered(UpdateStatus $status): ?Version
    {
        $available = Version::parse((string) $status->available_version);

        if ($available === null || $available->isPreRelease()) {
            return null;
        }

        $running = Version::running();

        return $running === null || $available->isNewerThan($running) ? $available : null;
    }

    public function askForCheck(): void
    {
        $this->change(function (UpdateStatus $status): void {
            $this->ensureConnected($status);
            $status->update(['asked_check_at' => CarbonImmutable::now()]);
        });
    }

    public function install(string $version, User $person): void
    {
        $this->change(function (UpdateStatus $status) use ($version, $person): void {
            $this->ensureConnected($status);

            if (UpdateRun::query()->open()->exists()) {
                $this->refuse(__('An update is already waiting or running.'));
            }

            if ($this->offered($status)?->text !== $version) {
                $this->refuse(__('This version is not available. Look for updates again.'));
            }

            $this->open($version, RunStatus::Waiting, RunTrigger::Person, $person);
        });
    }

    public function cancel(): void
    {
        $this->change(function (): void {
            $run = UpdateRun::query()->open()->first();

            if ($run === null) {
                $this->refuse(__('No update is waiting.'));
            }

            if ($run->status !== RunStatus::Waiting) {
                $this->refuse(__('The update has started and cannot be cancelled.'));
            }

            $run->delete();
            AuditLog::record('update.cancelled', $run, ['version' => [$run->from_version, $run->to_version]]);
        });
    }

    /**
     * @return array{action: 'none'|'check'|'install', runId: int|null, version: string|null, keepsBackups: int}
     */
    public function poll(string $engine, string $updaterVersion): array
    {
        return $this->change(function (UpdateStatus $status) use ($engine, $updaterVersion): array {
            $now = CarbonImmutable::now();
            $status->update(['seen_at' => $now, 'engine' => $engine, 'updater_version' => $updaterVersion]);
            $run = UpdateRun::query()->open()->first();

            if ($run !== null) {
                return $this->isDue($run, $now) ? $this->order($run, $now) : $this->answer('none');
            }

            if ($this->wantsCheck($status, $now)) {
                return $this->answer('check');
            }

            $version = $this->automaticVersion($status, $now);

            return $version === null
                ? $this->answer('none')
                : $this->order($this->open($version, RunStatus::Running, RunTrigger::Automatic), $now);
        });
    }

    public function closeAbandoned(): void
    {
        $isAnyAbandoned = UpdateRun::query()->open()
            ->where('reported_at', '<=', CarbonImmutable::now()->subMinutes(self::ABANDONED_MINUTES))
            ->exists();

        if ($isAnyAbandoned) {
            $this->change(fn (): null => null);
        }
    }

    /**
     * @template T
     *
     * @param  Closure(UpdateStatus): T  $callback
     * @return T
     */
    public function change(Closure $callback): mixed
    {
        [$answer, $refusal] = DB::transaction(function () use ($callback): array {
            $status = UpdateStatus::query()->lockForUpdate()->sole();
            $this->failAbandoned();

            try {
                return [$callback($status), null];
            } catch (ValidationException $refusal) {
                return [null, $refusal];
            }
        });

        if ($refusal !== null) {
            throw $refusal;
        }

        return $answer;
    }

    private function failAbandoned(): void
    {
        $run = UpdateRun::query()->open()
            ->where('reported_at', '<=', CarbonImmutable::now()->subMinutes(self::ABANDONED_MINUTES))
            ->first();

        if ($run === null) {
            return;
        }

        $run->update([
            'status' => RunStatus::Failed,
            'is_abandoned' => true,
            'finished_at' => $run->reported_at->addMinutes(self::ABANDONED_MINUTES),
        ]);
        AuditLog::record(RunStatus::Failed->auditAction(), $run, ['version' => [$run->from_version, $run->to_version]], isByServer: true);
    }

    private function isDue(UpdateRun $run, CarbonImmutable $now): bool
    {
        return $run->status === RunStatus::Waiting
            || ($run->step === null && $run->reported_at->isBefore($now->subMinutes(self::REPEAT_ORDER_MINUTES)));
    }

    /**
     * An update counts as running from the moment the updater knows of it, so nobody can cancel it halfway.
     *
     * @return array{action: 'install', runId: int, version: string, keepsBackups: int}
     */
    private function order(UpdateRun $run, CarbonImmutable $now): array
    {
        if ($run->status === RunStatus::Waiting) {
            $run->update(['status' => RunStatus::Running, 'started_at' => $now, 'reported_at' => $now]);
        }

        return $this->answer('install', $run);
    }

    /**
     * @template TAction of 'none'|'check'|'install'
     *
     * @param  TAction  $action
     * @return ($run is null ? array{action: TAction, runId: null, version: null, keepsBackups: int} : array{action: TAction, runId: int, version: string, keepsBackups: int})
     */
    private function answer(string $action, ?UpdateRun $run = null): array
    {
        return [
            'action' => $action,
            'runId' => $run?->id,
            'version' => $run?->to_version,
            'keepsBackups' => (int) config('monitor.updates.keeps_backups'),
        ];
    }

    private function wantsCheck(UpdateStatus $status, CarbonImmutable $now): bool
    {
        return $status->asked_check_at !== null
            || $status->checked_at === null
            || $status->checked_at->isBefore($now->subHours(self::CHECK_EVERY_HOURS));
    }

    /**
     * A version is tried once. After a failure, or after somebody went back by hand, a person decides.
     */
    private function automaticVersion(UpdateStatus $status, CarbonImmutable $now): ?string
    {
        $isWanted = config('monitor.updates.is_automatic') && Version::running() !== null && UpdateWindow::configured()->isOpen($now);
        $version = $isWanted ? $this->offered($status)?->text : null;

        return $version === null || UpdateRun::query()->where('to_version', $version)->exists() ? null : $version;
    }

    private function open(string $version, RunStatus $status, RunTrigger $trigger, ?User $person = null): UpdateRun
    {
        $now = CarbonImmutable::now();
        $run = UpdateRun::query()->create([
            'from_version' => (string) config('monitor.version'),
            'to_version' => $version,
            'status' => $status,
            'trigger' => $trigger,
            'requested_by' => $person?->id,
            'requested_by_name' => $person?->name,
            'reported_at' => $now,
            'started_at' => $status === RunStatus::Running ? $now : null,
        ])->refresh();
        AuditLog::record($status->auditAction(), $run, ['version' => [$run->from_version, $run->to_version]], isByServer: $person === null);

        return $run;
    }

    private function ensureConnected(UpdateStatus $status): void
    {
        if (! $this->isConnected($status)) {
            $this->refuse(__('The updater on the host does not report, so nothing can be done from here.'));
        }
    }

    private function refuse(string $message): never
    {
        throw ValidationException::withMessages(['version' => $message]);
    }
}
