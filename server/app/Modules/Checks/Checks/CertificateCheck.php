<?php

declare(strict_types=1);

namespace App\Modules\Checks\Checks;

use App\Core\Contracts\Check;
use App\Core\Contracts\DescribesFields;
use App\Core\Data\CheckResult;
use App\Core\Enums\ServiceStatus;
use App\Modules\Checks\Certificates\CertificateReader;

final readonly class CertificateCheck implements Check, DescribesFields
{
    private const int DEFAULT_PORT = 443;

    public function __construct(private CertificateReader $reader) {}

    public static function key(): string
    {
        return 'certificate';
    }

    public static function rules(): array
    {
        return [
            'host' => ['required', 'string', 'max:253', 'regex:/^[a-z0-9]([a-z0-9.\-]*[a-z0-9])?$/i'],
            'port' => ['nullable', 'integer', 'between:1,65535'],
            'timeoutSeconds' => ['nullable', 'integer', 'between:1,30'],
        ];
    }

    public static function fields(): array
    {
        return [
            'port' => ['default' => self::DEFAULT_PORT],
            'timeoutSeconds' => ['default' => HttpCheck::DEFAULT_TIMEOUT_SECONDS],
        ];
    }

    public function run(array $config): CheckResult
    {
        $startedAt = hrtime(true);
        $expiresAt = $this->reader->expiresAt(
            (string) $config['host'],
            (int) ($config['port'] ?? self::DEFAULT_PORT),
            (int) ($config['timeoutSeconds'] ?? HttpCheck::DEFAULT_TIMEOUT_SECONDS),
        );
        $duration = (int) round((hrtime(true) - $startedAt) / 1e6);
        $daysLeft = (int) floor(now()->diffInDays($expiresAt));
        $date = $expiresAt->format('Y-m-d');

        if ($expiresAt->isPast()) {
            return new CheckResult(ServiceStatus::Critical, __('The certificate expired on :date.', ['date' => $date]), $duration, ['daysLeft' => $daysLeft]);
        }

        return new CheckResult(
            $this->status($daysLeft, $config['limits'] ?? []),
            __('The certificate is valid until :date, days left: :days.', ['date' => $date, 'days' => $daysLeft]),
            $duration,
            ['daysLeft' => $daysLeft],
        );
    }

    /**
     * @param  array<string, int|float>  $limits
     */
    private function status(int $daysLeft, array $limits): ServiceStatus
    {
        $warningDays = $limits['certificate_warning_days'] ?? config('monitor.limits.certificate_warning_days');
        $criticalDays = $limits['certificate_critical_days'] ?? config('monitor.limits.certificate_critical_days');

        return match (true) {
            $daysLeft <= $criticalDays => ServiceStatus::Critical,
            $daysLeft <= $warningDays => ServiceStatus::Warning,
            default => ServiceStatus::Ok,
        };
    }
}
