<?php

declare(strict_types=1);

namespace App\Modules\Checks\Checks;

use App\Core\Contracts\Check;
use App\Core\Contracts\DescribesFields;
use App\Core\Data\CheckResult;
use App\Core\Enums\ServiceStatus;
use App\Modules\Checks\Http\PageFetcher;
use Illuminate\Support\Str;

final readonly class HealthReportCheck implements Check, DescribesFields
{
    private const int MAXIMUM_NAMES = 5;

    public function __construct(private PageFetcher $fetcher) {}

    public static function key(): string
    {
        return 'health';
    }

    public static function rules(): array
    {
        return [
            'url' => ['required', 'url:http,https', 'max:2000'],
            'timeoutSeconds' => ['nullable', 'integer', 'between:1,30'],
        ];
    }

    public static function fields(): array
    {
        return [
            'timeoutSeconds' => ['default' => HttpCheck::DEFAULT_TIMEOUT_SECONDS],
        ];
    }

    public function run(array $config): CheckResult
    {
        $page = $this->fetcher->fetch(
            (string) $config['url'],
            (int) ($config['timeoutSeconds'] ?? HttpCheck::DEFAULT_TIMEOUT_SECONDS),
            'application/health+json, application/json',
        );
        $report = json_decode($page->body, true, 32);
        $status = is_array($report) ? $this->status($report['status'] ?? null) : ServiceStatus::Unknown;

        if ($status === ServiceStatus::Unknown) {
            return new CheckResult(
                ServiceStatus::Critical,
                __('Answered with status :status, but without a readable health report.', ['status' => $page->status]),
                $page->durationMilliseconds,
            );
        }

        if ($status === ServiceStatus::Ok && $page->status >= 400) {
            return new CheckResult(
                ServiceStatus::Critical,
                __('The report passes, but the answer has status :status.', ['status' => $page->status]),
                $page->durationMilliseconds,
            );
        }

        return new CheckResult(
            $status,
            $this->summary($status, $this->affectedParts($report)),
            $page->durationMilliseconds,
        );
    }

    private function status(mixed $value): ServiceStatus
    {
        return match (is_string($value) ? strtolower($value) : '') {
            'pass', 'ok', 'up' => ServiceStatus::Ok,
            'warn' => ServiceStatus::Warning,
            'fail', 'error', 'down' => ServiceStatus::Critical,
            default => ServiceStatus::Unknown,
        };
    }

    /**
     * @param  array<array-key, mixed>  $report
     * @return list<string>
     */
    private function affectedParts(array $report): array
    {
        $names = [];

        foreach (is_array($report['checks'] ?? null) ? $report['checks'] : [] as $name => $results) {
            foreach (is_array($results) ? $results : [] as $result) {
                $status = $this->status(is_array($result) ? ($result['status'] ?? null) : null);

                if ($status === ServiceStatus::Warning || $status === ServiceStatus::Critical) {
                    $names[] = $this->printable((string) $name);

                    break;
                }
            }
        }

        return $names;
    }

    /**
     * @param  list<string>  $affectedParts
     */
    private function summary(ServiceStatus $status, array $affectedParts): string
    {
        $summary = match ($status) {
            ServiceStatus::Ok => __('The service reports that everything passes.'),
            ServiceStatus::Warning => __('The service reports a warning.'),
            default => __('The service reports a failure.'),
        };

        if ($status === ServiceStatus::Ok || $affectedParts === []) {
            return $summary;
        }

        $names = implode(', ', array_slice($affectedParts, 0, self::MAXIMUM_NAMES));
        $more = count($affectedParts) - self::MAXIMUM_NAMES;

        return $summary.' '.($more > 0
            ? __('Affected: :names and :count more.', ['names' => $names, 'count' => $more])
            : __('Affected: :names.', ['names' => $names]));
    }

    private function printable(string $name): string
    {
        return Str::limit((string) preg_replace('/[^\x20-\x7E\p{L}\p{N}]/u', '', mb_scrub($name, 'UTF-8')), 80, '...');
    }
}
