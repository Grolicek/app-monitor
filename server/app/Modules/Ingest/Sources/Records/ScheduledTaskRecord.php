<?php

declare(strict_types=1);

namespace App\Modules\Ingest\Sources\Records;

use App\Core\Data\IncomingEvent;
use App\Core\Enums\EventType;
use App\Modules\Ingest\Reading\Fields;
use App\Modules\Ingest\Reading\Redactor;
use App\Modules\Ingest\Reading\TaskIdentity;

final readonly class ScheduledTaskRecord implements RecordReader
{
    public function __construct(private RecordFactory $factory, private Redactor $redactor) {}

    public function read(Fields $record): ?IncomingEvent
    {
        $task = TaskIdentity::from($record, 'repeat_seconds');
        $status = $record->text('status', 30);

        if ($task === null || $status === null) {
            return null;
        }

        return $this->factory->make(
            type: EventType::ScheduledTask,
            record: $record,
            groupKey: $task->groupKey(),
            name: $this->redactor->text($task->name) ?? $task->name,
            status: $status,
            payload: [
                'cron' => $task->cron,
                'timezone' => $task->timezone,
                'repeatSeconds' => $task->repeatSeconds,
                'message' => $this->redactor->text($record->text('exception_preview', 1000)),
                ...$this->factory->counters($record),
            ],
        );
    }
}
