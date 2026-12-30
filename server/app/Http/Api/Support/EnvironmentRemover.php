<?php

declare(strict_types=1);

namespace App\Http\Api\Support;

use App\Models\Environment;
use App\Models\Project;
use App\Modules\Ingest\Removal\DeleteRemovedData;
use App\Modules\Ingest\Security\EnvironmentDirectory;
use Illuminate\Support\Facades\DB;

/**
 * Hides an environment or a project at once, which also ends its tokens, and leaves the deletion of the data to a job.
 */
final readonly class EnvironmentRemover
{
    public function __construct(private EnvironmentDirectory $directory) {}

    public function remove(Environment $environment): void
    {
        DB::transaction(fn () => $this->hide($environment));

        $this->directory->forget($environment);
        DeleteRemovedData::dispatch();
    }

    public function removeProject(Project $project): void
    {
        $environments = $project->environments()->get();

        DB::transaction(function () use ($project, $environments): void {
            $environments->each($this->hide(...));
            $this->hide($project);
        });

        $environments->each($this->directory->forget(...));
        DeleteRemovedData::dispatch();
    }

    /**
     * No name produces a slug with a tilde, so the freed slug never meets a new one.
     */
    private function hide(Environment|Project $record): void
    {
        $record->update(['slug' => "~{$record->id}"]);
        $record->delete();
    }
}
