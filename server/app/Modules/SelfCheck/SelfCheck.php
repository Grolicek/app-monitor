<?php

declare(strict_types=1);

namespace App\Modules\SelfCheck;

use App\Models\Workspace;
use App\Modules\Mail\CertificateWatch;
use Illuminate\Contracts\Foundation\Application;

final readonly class SelfCheck
{
    public function __construct(
        private Application $app,
        private SchedulerPulse $scheduler,
        private WaitingJobs $jobs,
        private LateChecks $checks,
        private CertificateWatch $mailCertificate,
    ) {}

    /**
     * The most serious finding comes first.
     *
     * @return list<Finding>
     */
    public function findings(Workspace $workspace): array
    {
        $findings = $this->ofInstallation();
        $lateChecks = $this->isMoving($findings) && ! $workspace->isDemo() ? $this->checks->find($workspace) : null;

        if ($lateChecks !== null) {
            array_unshift($findings, $lateChecks);
        }

        $isAnybodyNotified = $workspace->channels()->where('is_enabled', true)->exists()
            || $workspace->memberships()->active()->where('is_notified', true)->exists();

        if (! $isAnybodyNotified) {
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

        if ($this->mailCertificate->isUsed()) {
            $expiresAt = $this->mailCertificate->expiresAt();

            if ($this->mailCertificate->needsAttention($expiresAt)) {
                $findings[] = new Finding(Finding::MAIL_CERTIFICATE, $expiresAt);
            }
        }

        return $findings;
    }

    /**
     * A stopped scheduler or queue already explains why no check runs.
     *
     * @param  list<Finding>  $findings
     */
    private function isMoving(array $findings): bool
    {
        return array_intersect(array_column($findings, 'key'), [Finding::SCHEDULER, Finding::QUEUE]) === [];
    }
}
