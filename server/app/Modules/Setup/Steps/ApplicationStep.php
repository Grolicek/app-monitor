<?php

declare(strict_types=1);

namespace App\Modules\Setup\Steps;

use App\Core\Enums\ServiceStatus;
use App\Models\Environment;
use Illuminate\Database\Eloquent\Builder;

final readonly class ApplicationStep implements SetupStep
{
    public static function key(): string
    {
        return 'application';
    }

    public static function isRequired(): bool
    {
        return false;
    }

    public function isDone(): bool
    {
        return $this->reporting()->exists();
    }

    public function check(): StepCheck
    {
        $environment = $this->reporting()->with('project')->orderByDesc('last_event_at')->first();

        return $environment === null
            ? new StepCheck(ServiceStatus::Unknown, __('No application has sent a record yet.'))
            : new StepCheck(ServiceStatus::Ok, __(':project sends its records.', ['project' => $environment->project->name]));
    }

    /** @return Builder<Environment> */
    private function reporting(): Builder
    {
        return Environment::query()
            ->whereNotNull('last_event_at')
            ->whereHas('project.workspace', fn (Builder $workspace) => $workspace->whereRaw("coalesce(workspaces.settings->>'isDemo', 'false') <> 'true'"));
    }
}
