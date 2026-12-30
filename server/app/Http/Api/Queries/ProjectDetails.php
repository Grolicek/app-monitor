<?php

declare(strict_types=1);

namespace App\Http\Api\Queries;

use App\Models\Environment;
use App\Models\Project;
use Illuminate\Database\Eloquent\Collection;

final readonly class ProjectDetails
{
    public function __construct(private EnvironmentSummaries $summaries) {}

    /**
     * @param  Collection<int, Project>  $projects
     * @return list<array<string, mixed>>
     */
    public function read(Collection $projects): array
    {
        $environments = Environment::query()
            ->with('project')
            ->whereIn('project_id', $projects->modelKeys())
            ->orderByDesc('is_production')
            ->orderBy('name')
            ->get()
            ->toBase();
        $summaries = collect($this->summaries->for($environments))->groupBy('projectSlug');

        return array_values($projects->map(fn (Project $project): array => [
            'id' => $project->id,
            'slug' => $project->slug,
            'name' => $project->name,
            'platform' => $project->platform,
            'observeOnly' => $project->observe_only,
            'environments' => array_values($summaries->get($project->slug)?->all() ?? []),
        ])->all());
    }

    /** @return array<string, mixed> */
    public function one(Project $project): array
    {
        return $this->read(new Collection([$project]))[0];
    }
}
