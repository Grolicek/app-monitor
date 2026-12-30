<?php

declare(strict_types=1);

namespace App\Modules\SelfCheck\Http;

use App\Modules\Mail\CertificateWatch;
use App\Modules\SelfCheck\DatabaseProbe;
use App\Modules\SelfCheck\Finding;
use App\Modules\SelfCheck\SchedulerPulse;
use App\Modules\SelfCheck\SelfCheck;
use App\Modules\SelfCheck\WaitingJobs;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

/**
 * Reports on the monitor itself for a person or for another monitor. Strangers learn only the overall status.
 */
final readonly class HealthController
{
    private const array SEVERITIES = [HealthAnswer::PASS, HealthAnswer::WARN, HealthAnswer::FAIL];

    public function __construct(
        private DatabaseProbe $database,
        private SelfCheck $selfCheck,
        private SchedulerPulse $scheduler,
        private WaitingJobs $jobs,
        private HealthReader $reader,
        private CertificateWatch $mailCertificate,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $checks = $this->checks();
        $status = self::SEVERITIES[max(array_map(
            fn (array $check): int => (int) array_search($check['status'], self::SEVERITIES, true),
            $checks,
        ))];

        if (! $this->reader->maySeeDetails($request)) {
            return HealthAnswer::make(['status' => $status]);
        }

        return HealthAnswer::make(['status' => $status, 'checks' => array_map(fn (array $check): array => [$check], $checks)]);
    }

    /**
     * @return non-empty-array<string, array<string, mixed>>
     */
    private function checks(): array
    {
        $answerTime = $this->database->answerTime();
        $time = CarbonImmutable::now()->toIso8601ZuluString();
        $database = [
            'componentType' => 'datastore',
            'observedValue' => $answerTime,
            'observedUnit' => 'ms',
            'status' => $answerTime === null ? HealthAnswer::FAIL : HealthAnswer::PASS,
            'time' => $time,
        ];

        if ($answerTime === null) {
            return ['database:responseTime' => $database];
        }

        try {
            return ['database:responseTime' => $database, ...$this->ownParts($time)];
        } catch (Throwable $exception) {
            report($exception);

            return ['database:responseTime' => $database, 'monitor:state' => [
                'componentType' => 'component', 'status' => HealthAnswer::FAIL, 'time' => $time,
            ]];
        }
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function ownParts(string $time): array
    {
        $found = array_column($this->selfCheck->ofInstallation(), 'key');
        $statusOf = fn (string $key, string $whenFound): string => in_array($key, $found, true) ? $whenFound : HealthAnswer::PASS;

        return [
            'scheduler:lastRun' => [
                'componentType' => 'component',
                'observedValue' => $this->scheduler->lastBeat()?->toIso8601ZuluString(),
                'status' => $statusOf(Finding::SCHEDULER, HealthAnswer::FAIL),
                'time' => $time,
            ],
            'queue:oldestJob' => [
                'componentType' => 'component',
                'observedValue' => $this->secondsSince($this->jobs->oldestDueSince()),
                'observedUnit' => 's',
                'status' => $statusOf(Finding::QUEUE, HealthAnswer::FAIL),
                'time' => $time,
            ],
            'application:debugMode' => [
                'componentType' => 'system',
                'observedValue' => (bool) config('app.debug'),
                'status' => $statusOf(Finding::DEBUG, HealthAnswer::WARN),
                'time' => $time,
            ],
            ...($this->mailCertificate->isUsed() ? ['mail:certificate' => [
                'componentType' => 'system',
                'observedValue' => $this->mailCertificate->expiresAt()?->toIso8601ZuluString(),
                'status' => $statusOf(Finding::MAIL_CERTIFICATE, HealthAnswer::WARN),
                'time' => $time,
            ]] : []),
        ];
    }

    private function secondsSince(?CarbonImmutable $moment): int
    {
        return $moment === null ? 0 : max(0, CarbonImmutable::now()->getTimestamp() - $moment->getTimestamp());
    }
}
