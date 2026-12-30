<?php

declare(strict_types=1);

namespace App\Modules\Problems\Notifications;

use App\Core\Events\ProblemResolved;

final readonly class SendRecovery
{
    public function __construct(private NotificationPlanner $planner) {}

    public function handle(ProblemResolved $event): void
    {
        $this->planner->planRecovery($event->problem);
    }
}
