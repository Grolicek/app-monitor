<?php

declare(strict_types=1);

namespace App\Http\Api\Controllers;

use App\Http\Api\Queries\QueuesQuery;
use App\Http\Api\Queries\TasksQuery;
use App\Http\Api\Support\Answer;
use App\Models\Environment;
use App\Models\Workspace;
use Illuminate\Http\JsonResponse;

final class WorkController
{
    public function queues(Workspace $workspace, Environment $environment, QueuesQuery $queues): JsonResponse
    {
        return Answer::list($queues->read($environment));
    }

    public function tasks(Workspace $workspace, Environment $environment, TasksQuery $tasks): JsonResponse
    {
        return Answer::list($tasks->read($environment));
    }
}
