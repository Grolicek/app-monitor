<?php

declare(strict_types=1);

namespace App\Http\Api\Controllers;

use App\Http\Api\Resources\SettingsResource;
use App\Http\Api\Support\Answer;
use App\Http\Api\Support\ModuleConfig;
use App\Models\IssueConnection;
use App\Models\Project;
use App\Models\Workspace;
use App\Modules\Issues\IssueUnlinker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final readonly class IssueConnectionController
{
    public function __construct(private SettingsResource $resource, private ModuleConfig $modules, private IssueUnlinker $issues) {}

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
        $config = $request->array('config');
        $connection = DB::transaction(fn (): IssueConnection => $this->save($workspace, $project, $input, $config));

        return Answer::record($this->resource->issueConnection($connection));
    }

    public function destroy(Workspace $workspace, Project $project): JsonResponse
    {
        DB::transaction(function () use ($project): void {
            $connection = $project->issueConnection()->lockForUpdate()->first();

            if ($connection !== null) {
                $this->issues->unlinkAll($connection);
                $connection->delete();
            }
        });

        return Answer::none();
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  array<string, mixed>  $config
     */
    private function save(Workspace $workspace, Project $project, array $input, array $config): IssueConnection
    {
        $type = $input['type'];
        $current = $project->issueConnection()->lockForUpdate()->first();
        $stored = $current?->type === $type ? $current->config : [];
        $validated = $this->modules->validate($workspace, ModuleConfig::ISSUE_TRACKERS, $type, $config, $stored);

        if ($current !== null && $this->modules->leadsElsewhere(ModuleConfig::ISSUE_TRACKERS, $type, $stored, $validated)) {
            $this->issues->unlinkAll($current);
        }

        return IssueConnection::query()->updateOrCreate(['project_id' => $project->id], [
            'type' => $type,
            'config' => $validated,
            'is_enabled' => $input['isEnabled'] ?? $current->is_enabled ?? true,
            'last_error' => null,
        ]);
    }
}
