<?php

declare(strict_types=1);

namespace App\Modules\Issues;

use App\Models\Problem;

final class ProblemLink
{
    public static function to(Problem $problem): string
    {
        $problem->loadMissing('environment.project.workspace');
        $workspace = $problem->environment->project->workspace->slug;

        return rtrim((string) config('app.url'), '/')."/{$workspace}/problems/{$problem->id}";
    }
}
