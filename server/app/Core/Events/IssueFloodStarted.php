<?php

declare(strict_types=1);

namespace App\Core\Events;

use App\Models\Project;

/** Fired at most once an hour for a project whose problems exceed the limit of new issues. */
final readonly class IssueFloodStarted
{
    public function __construct(public Project $project, public int $maximumPerHour) {}
}
