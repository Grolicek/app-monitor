<?php

declare(strict_types=1);

namespace App\Modules\Ingest\Recording;

use App\Core\Enums\ServiceStatus;
use App\Modules\Ingest\Reading\Fields;
use App\Modules\Ingest\Reading\Redactor;
use Illuminate\Validation\ValidationException;

/**
 * Reads the answer of a health endpoint in the application/health+json format.
 */
final readonly class HealthReportReader
{
    private const int MAXIMUM_CHECKS = 50;

    public function __construct(private Redactor $redactor) {}

    public function read(Fields $fields): ServiceReport
    {
        $service = ServiceReport::serviceName($fields);
        $kind = ServiceReport::kind($fields);
        $httpStatus = $fields->integer('httpStatus', 0, 999);
        $report = new Fields($fields->list('report'));
        $didAnswer = $fields->list('report') !== [];

        if (! $didAnswer && $httpStatus === null && ! $fields->has('error')) {
            throw ValidationException::withMessages(['report' => 'Send a report, or an error when the service did not answer.']);
        }

        $status = $this->status($didAnswer, $httpStatus, ReportedStatus::from($report->text('status', 30)));
        $checks = $this->checks($report->list('checks'));
        $output = $this->redactor->text($fields->text('error', 1000) ?? $report->text('output', 1000));

        if ($checks === [] || $output !== null) {
            array_unshift($checks, [
                'name' => 'response',
                'status' => $status->value,
                'value' => $httpStatus === null || $httpStatus === 0 ? null : "HTTP {$httpStatus}",
                'output' => $output,
            ]);
        }

        return new ServiceReport(
            service: $service,
            kind: $kind,
            status: $status,
            health: $checks,
            release: $report->text('releaseId') ?? $report->text('version'),
            expectedEverySeconds: null,
            didAnswer: $didAnswer,
        );
    }

    private function status(bool $didAnswer, ?int $httpStatus, ?ServiceStatus $reported): ServiceStatus
    {
        if (! $didAnswer || $httpStatus >= 400 || $httpStatus === 0) {
            return ServiceStatus::Critical;
        }

        return $reported ?? ServiceStatus::Unknown;
    }

    /**
     * @param  array<array-key, mixed>  $checks
     * @return list<array{name: string, status: string, value: string|null, output: string|null}>
     */
    private function checks(array $checks): array
    {
        $entries = [];

        foreach ($checks as $name => $measurements) {
            if (! is_array($measurements)) {
                continue;
            }

            foreach (array_is_list($measurements) ? $measurements : [$measurements] as $measurement) {
                if (count($entries) >= self::MAXIMUM_CHECKS) {
                    return $entries;
                }

                if (is_array($measurement)) {
                    $entries[] = $this->entry(Fields::shorten(str_replace("\0", '', (string) $name), 150), new Fields($measurement));
                }
            }
        }

        return $entries;
    }

    /**
     * @return array{name: string, status: string, value: string|null, output: string|null}
     */
    private function entry(string $name, Fields $measurement): array
    {
        $value = $measurement->text('observedValue', 100)
            ?? match ($measurement->boolean('observedValue')) {
                true => 'true',
                false => 'false',
                null => null,
            };
        $unit = $measurement->text('observedUnit', 30);

        return [
            'name' => $name,
            'status' => (ReportedStatus::from($measurement->text('status', 30)) ?? ServiceStatus::Unknown)->value,
            'value' => $this->redactor->text($value !== null && $unit !== null ? "{$value} {$unit}" : $value),
            'output' => $this->redactor->text($measurement->text('output', 1000)),
        ];
    }
}
