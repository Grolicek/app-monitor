<?php

declare(strict_types=1);

namespace App\Http\Api\Controllers;

use App\Http\Api\Queries\ProjectDetails;
use App\Http\Api\Queries\WorkspaceOverview;
use App\Http\Api\Support\Access;
use App\Http\Api\Support\Answer;
use App\Http\Api\Support\EnvironmentRemover;
use App\Http\Api\Support\UniqueSlug;
use App\Models\Project;
use App\Models\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final readonly class ProjectController
{
    public function __construct(private ProjectDetails $details, private WorkspaceOverview $overview) {}

    public function index(Workspace $workspace, Access $access): JsonResponse
    {
        return Answer::list($this->details->read($access->projects()->orderBy('name')->orderBy('id')->get()));
    }

    public function show(Workspace $workspace, Project $project): JsonResponse
    {
        return Answer::record($this->details->one($project));
    }

    public function store(Request $request, Workspace $workspace): JsonResponse
    {
        $input = $request->validate($this->rules('required'), attributes: ['name' => __('fields.name.project')]);
        $project = $workspace->projects()->create([
            'name' => $input['name'],
            'slug' => UniqueSlug::for($input['name'], $workspace->projects(), 'project'),
            'platform' => $input['platform'],
            'observe_only' => $input['observeOnly'] ?? true,
        ]);
        $this->overview->forget($workspace);

        return Answer::record($this->details->one($project), 201);
    }

    public function update(Request $request, Workspace $workspace, Project $project): JsonResponse
    {
        $input = $request->validate($this->rules('sometimes'), attributes: ['name' => __('fields.name.project')]);
        $project->update([
            'name' => $input['name'] ?? $project->name,
            'platform' => $input['platform'] ?? $project->platform,
            'observe_only' => $input['observeOnly'] ?? $project->observe_only,
        ]);
        $this->overview->forget($workspace);

        return Answer::record($this->details->one($project));
    }

    public function destroy(Workspace $workspace, Project $project, EnvironmentRemover $remover): JsonResponse
    {
        $remover->removeProject($project);
        $this->overview->forget($workspace);

        return Answer::none();
    }

    /** @return array<string, list<mixed>> */
    private function rules(string $presence): array
    {
        return [
            'name' => [$presence, 'required', 'string', 'max:100'],
            'platform' => [$presence, 'required', 'string', 'max:30', 'regex:/^[a-z0-9-]+$/'],
            'observeOnly' => ['sometimes', 'boolean'],
        ];
    }
}
