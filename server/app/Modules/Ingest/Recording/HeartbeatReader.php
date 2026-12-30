<?php

declare(strict_types=1);

namespace App\Modules\Ingest\Recording;

use App\Core\Enums\ServiceStatus;
use App\Modules\Ingest\Reading\Fields;
use App\Modules\Ingest\Reading\Redactor;
use Illuminate\Validation\ValidationException;

final readonly class HeartbeatReader
{
    public const string ENTRY = 'heartbeat';

    private const int LONGEST_INTERVAL_SECONDS = 31_536_000;

    public function __construct(private Redactor $redactor) {}

    public function read(Fields $fields): ServiceReport
    {
        $status = ReportedStatus::from($fields->text('status', 30));

        if ($fields->has('status') && $status === null) {
            throw ValidationException::withMessages(['status' => 'The status must be ok, warning or critical.']);
        }

        $summary = $this->redactor->text($fields->text('summary', 1000));

        return new ServiceReport(
            service: ServiceReport::serviceName($fields),
            kind: ServiceReport::kind($fields),
            status: $status,
            health: $summary === null ? null : [[
                'name' => self::ENTRY,
                'status' => ($status ?? ServiceStatus::Ok)->value,
                'value' => null,
                'output' => $summary,
            ]],
            release: $fields->text('release'),
            expectedEverySeconds: $fields->integer('expectedEverySeconds', 1, self::LONGEST_INTERVAL_SECONDS),
            didAnswer: true,
        );
    }
}
