<?php

declare(strict_types=1);

namespace App\Modules\SelfCheck;

use App\Models\Workspace;
use Illuminate\Contracts\Foundation\Application;

final readonly class SelfCheck
{
    public function __construct(
        private Application $app,
        private SchedulerPulse $scheduler,
        private WaitingJobs $jobs,
    ) {}

    /**
     * The most serious finding comes first.
     *
     * @return list<Finding>
     */
    public function findings(Workspace $workspace): array
    {
        $findings = $this->ofInstallation();

        if ($workspace->channels()->where('is_enabled', true)->doesntExist()) {
            $findings[] = new Finding(Finding::CHANNEL);
        }

        return $findings;
    }

    /**
     * @return list<Finding>
     */
    public function ofInstallation(): array
    {
        $findings = [];
        $oldestJob = $this->jobs->oldestDueSince();

        if ($this->scheduler->isLate()) {
            $findings[] = new Finding(Finding::SCHEDULER, $this->scheduler->lastBeat());
        }

        if ($this->jobs->isLate($oldestJob)) {
            $findings[] = new Finding(Finding::QUEUE, $oldestJob);
        }

        if ($this->app->isProduction() && (bool) config('app.debug')) {
            $findings[] = new Finding(Finding::DEBUG);
        }

        return $findings;
    }
}
