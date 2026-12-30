<?php

declare(strict_types=1);

namespace App\Modules\Updates\Http;

use App\Http\Api\Support\Format;
use App\Models\UpdateRun;
use App\Modules\Setup\Hints\HostCommands;
use App\Modules\Updates\UpdateDesk;
use App\Modules\Updates\UpdateWindow;
use App\Modules\Updates\Version;
use Carbon\CarbonImmutable;

final readonly class UpdatesResource
{
    private const int SHOWN_RUNS = 20;

    public function __construct(private UpdateDesk $desk, private HostCommands $commands) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        $this->desk->closeAbandoned();
        $status = $this->desk->status();
        $isConnected = $this->desk->isConnected($status);
        $isReleased = Version::running() !== null;
        $offered = $this->desk->offered($status);
        $runs = UpdateRun::query()->orderByDesc('id')->limit(self::SHOWN_RUNS)->get();
        $open = $runs->first(fn (UpdateRun $run): bool => $run->status->isOpen());

        return [
            'version' => (string) config('monitor.version'),
            'isReleased' => $isReleased,
            'updater' => [
                'isConnected' => $isConnected,
                'seenAt' => Format::time($status->seen_at),
                'engine' => $status->engine,
                'version' => $status->updater_version,
                'command' => $isConnected ? null : $this->commands->installUpdater(),
            ],
            'available' => $offered === null ? null : [
                'version' => $offered->text,
                'notes' => (string) $status->notes,
                'publishedAt' => Format::time($status->published_at),
            ],
            'checkedAt' => Format::time($status->checked_at),
            'checkError' => $status->check_error,
            'isChecking' => $isConnected && $status->asked_check_at !== null,
            'nextWindowAt' => $isReleased && config('monitor.updates.is_automatic')
                ? Format::time(UpdateWindow::configured()->nextStart(CarbonImmutable::now()))
                : null,
            'run' => $open === null ? null : $this->run($open),
            'runs' => $runs->map($this->run(...))->all(),
        ];
    }

    /** @return array<string, mixed> */
    private function run(UpdateRun $run): array
    {
        return [
            'id' => $run->id,
            'from' => $run->from_version,
            'to' => $run->to_version,
            'status' => $run->status->value,
            'step' => $run->step?->value,
            'trigger' => $run->trigger->value,
            'requestedBy' => $run->requested_by_name === null ? null : ['id' => $run->requested_by, 'name' => $run->requested_by_name],
            'message' => $run->is_abandoned
                ? __('The updater sent no news for 30 minutes. Look at its log on the host.')
                : $run->message,
            'backup' => $run->backup_name === null ? null : ['name' => $run->backup_name, 'bytes' => $run->backup_bytes],
            'startedAt' => Format::time($run->started_at),
            'finishedAt' => Format::time($run->finished_at),
        ];
    }
}
