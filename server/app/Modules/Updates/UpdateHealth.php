<?php

declare(strict_types=1);

namespace App\Modules\Updates;

use App\Core\Enums\ServiceStatus;
use App\Models\UpdateRun;
use App\Modules\Updates\Enums\RunStatus;
use Carbon\CarbonImmutable;

/**
 * One line about updates for the page with the state of the server.
 */
final readonly class UpdateHealth
{
    public function __construct(private UpdateDesk $desk) {}

    /** @return array{ServiceStatus, string|null, CarbonImmutable|null} */
    public function read(): array
    {
        $this->desk->closeAbandoned();
        $status = $this->desk->status();
        $last = UpdateRun::query()->whereNotNull('finished_at')->orderByDesc('id')->first();

        return [
            match (true) {
                ! $this->desk->isConnected($status) => ServiceStatus::Unknown,
                in_array($last?->status, [RunStatus::Returned, RunStatus::Failed], true) => ServiceStatus::Warning,
                default => ServiceStatus::Ok,
            },
            $this->desk->offered($status)?->text,
            $last?->finished_at,
        ];
    }
}
