<?php

declare(strict_types=1);

namespace App\Modules\Ingest\Recording;

use App\Core\Enums\ChangedPart;
use App\Core\Events\EnvironmentChanged;
use App\Models\Environment;
use App\Models\ScheduledTask;
use App\Modules\Ingest\Reading\Fields;
use App\Modules\Ingest\Reading\Redactor;
use App\Modules\Ingest\Reading\TaskIdentity;
use App\Modules\Ingest\Storage\GroupHash;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Saves the complete list of scheduled tasks and forgets the tasks that left it.
 */
final readonly class ScheduleRecorder
{
    public function __construct(private Redactor $redactor, private Dispatcher $events) {}

    public function record(Environment $environment, Fields $report): int
    {
        if (! $report->has('tasks')) {
            throw ValidationException::withMessages(['tasks' => 'The tasks field is required.']);
        }

        $entries = $report->list('tasks');
        $tasks = $this->identities($entries);

        if ($entries !== [] && $tasks === []) {
            throw ValidationException::withMessages(['tasks' => 'Every task needs a name and a valid cron expression.']);
        }

        DB::transaction(function () use ($environment, $tasks): void {
            $this->save($environment, $tasks);
            $environment->scheduledTasks()->whereNotIn('group_hash', array_keys($tasks))->delete();
        });
        $this->events->dispatch(new EnvironmentChanged($environment->id, ChangedPart::Schedule));

        return count($tasks);
    }

    /**
     * @param  array<array-key, mixed>  $entries
     * @return array<string, TaskIdentity>
     */
    private function identities(array $entries): array
    {
        $tasks = [];

        foreach (array_slice($entries, 0, Ceiling::Tasks->value) as $entry) {
            $task = TaskIdentity::from(Fields::from($entry), 'repeatSeconds');

            if ($task !== null) {
                $tasks[GroupHash::of($task->groupKey())] = $task;
            }
        }

        ksort($tasks, SORT_STRING);

        return $tasks;
    }

    /**
     * The due date of a known task moves only with its runs, otherwise a missed run would never show.
     *
     * @param  array<string, TaskIdentity>  $tasks
     */
    private function save(Environment $environment, array $tasks): void
    {
        $now = CarbonImmutable::now();
        $dueTasks = $environment->scheduledTasks()->whereNotNull('next_due_at')->pluck('group_hash')->flip()->all();
        $rows = [];

        foreach ($tasks as $groupHash => $task) {
            $rows[] = [
                'environment_id' => $environment->id,
                'group_hash' => (string) $groupHash,
                'name' => $this->redactor->text($task->name) ?? $task->name,
                'cron' => $task->cron,
                'timezone' => $task->timezone,
                'repeat_seconds' => $task->repeatSeconds,
                'listed_at' => $now,
                'next_due_at' => isset($dueTasks[$groupHash]) ? null : $task->nextDueAfter($now),
            ];
        }

        if ($rows === []) {
            return;
        }

        ScheduledTask::query()->upsert($rows, ['environment_id', 'group_hash'], [
            'name',
            'listed_at',
            'updated_at',
            'next_due_at' => DB::raw('coalesce(scheduled_tasks.next_due_at, excluded.next_due_at)'),
        ]);
    }
}
