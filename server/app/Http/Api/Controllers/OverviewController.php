<?php

declare(strict_types=1);

namespace App\Http\Api\Controllers;

use App\Http\Api\Queries\WorkspaceOverview;
use App\Http\Api\Support\Access;
use App\Http\Api\Support\Answer;
use App\Models\Workspace;
use Illuminate\Http\JsonResponse;

final class OverviewController
{
    public function __invoke(Workspace $workspace, Access $access, WorkspaceOverview $overview): JsonResponse
    {
        return Answer::record($overview->read($access));
    }
}
