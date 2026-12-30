<?php

declare(strict_types=1);

namespace App\Modules\Checks;

use App\Core\Contracts\Check as CheckContract;
use App\Core\Data\CheckResult;
use App\Core\Enums\ServiceStatus;
use App\Core\ModuleRegistry;
use App\Models\Check;
use Illuminate\Support\Str;
use Throwable;

final readonly class CheckRunner
{
    private const array LIMITS = ['certificate_warning_days', 'certificate_critical_days'];

    private const int MAXIMUM_SUMMARY_LENGTH = 500;

    public function __construct(private ModuleRegistry $modules) {}

    public function run(Check $check): CheckResult
    {
        $startedAt = now();
        $result = $this->measure($check);

        $check->update([
            'last_status' => $result->status,
            'last_summary' => Str::limit($result->summary, self::MAXIMUM_SUMMARY_LENGTH, '...'),
            'consecutive_failures' => $result->status === ServiceStatus::Ok ? 0 : $check->consecutive_failures + 1,
            'last_run_at' => $startedAt,
        ]);

        return $result;
    }

    private function measure(Check $check): CheckResult
    {
        try {
            return $this->modules->get(CheckContract::class, $check->type)->run([
                ...$check->config,
                'limits' => $this->limitsOf($check),
            ]);
        } catch (CheckFailure $failure) {
            return new CheckResult(ServiceStatus::Critical, $failure->getMessage());
        } catch (Throwable $exception) {
            report($exception);

            return new CheckResult(ServiceStatus::Unknown, 'The check could not be run. The log of the server has the reason.');
        }
    }

    /**
     * @return array<string, int|float>
     */
    private function limitsOf(Check $check): array
    {
        $check->loadMissing('environment');
        $limits = [];

        foreach (self::LIMITS as $key) {
            $limits[$key] = $check->environment->limit($key);
        }

        return $limits;
    }
}
