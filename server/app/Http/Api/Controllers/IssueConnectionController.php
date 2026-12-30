<?php

declare(strict_types=1);

namespace App\Http\Api\Controllers;

use App\Http\Api\Resources\SettingsResource;
use App\Http\Api\Support\Answer;
use App\Http\Api\Support\ModuleConfig;
use App\Models\IssueConnection;
use App\Models\Project;
use App\Models\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final readonly class IssueConnectionController
{
    public function __construct(private SettingsResource $resource, private ModuleConfig $modules) {}

    public function show(Workspace $workspace, Project $project): JsonResponse
    {
        $connection = $project->issueConnection;

        return Answer::record($connection === null ? null : $this->resource->issueConnection($connection));
    }

    public function update(Request $request, Workspace $workspace, Project $project): JsonResponse
    {
        $input = $request->validate([
            'type' => ['required', $this->modules->knownTypes(ModuleConfig::ISSUE_TRACKERS)],
            'config' => ['sometimes', 'array'],
            'isEnabled' => ['sometimes', 'boolean'],
        ]);
        $current = $project->issueConnection;
        $stored = $current?->type === $input['type'] ? $current->config : [];
        $connection = IssueConnection::query()->updateOrCreate(['project_id' => $project->id], [
            'type' => $input['type'],
            'config' => $this->modules->validate($workspace, ModuleConfig::ISSUE_TRACKERS, $input['type'], $request->array('config'), $stored),
            'is_enabled' => $input['isEnabled'] ?? $current->is_enabled ?? true,
            'last_error' => null,
        ]);

        return Answer::record($this->resource->issueConnection($connection));
    }

    public function destroy(Workspace $workspace, Project $project): JsonResponse
    {
        $project->issueConnection?->delete();

        return Answer::none();
    }
}
