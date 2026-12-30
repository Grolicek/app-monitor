<?php

declare(strict_types=1);

namespace Monitor\Laravel\Beat;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Foundation\Application;
use Monitor\Laravel\Support\TaskDescription;

final readonly class ScheduleList
{
    public function __construct(private Application $app) {}

    /**
     * @return array{t: string, tasks: list<array{name: string, cron: string, timezone: string, repeatSeconds: int}>}
     */
    public function record(): array
    {
        $tasks = [];
        $environment = $this->app->environment();

        foreach ($this->app->make(Schedule::class)->events() as $event) {
            $task = TaskDescription::of($event, $this->app->basePath());

            if ($task->name !== Beat::TASK_NAME && $event->runsInEnvironment($environment)) {
                $tasks[] = $task->toArray();
            }
        }

        return ['t' => 'monitor-schedule', 'tasks' => $tasks];
    }
}
