<?php

declare(strict_types=1);

namespace App\Http\Api\Controllers;

use App\Http\Api\Resources\SettingsResource;
use App\Http\Api\Support\Answer;
use App\Http\Api\Support\ModuleConfig;
use App\Models\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final readonly class SettingsController
{
    public function __construct(private SettingsResource $resource, private ModuleConfig $modules) {}

    public function show(Workspace $workspace): JsonResponse
    {
        return Answer::record($this->resource->workspace($workspace));
    }

    public function update(Request $request, Workspace $workspace): JsonResponse
    {
        $input = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:100'],
            'locale' => ['sometimes', 'required', Rule::in(['en', 'sk'])],
            'timezone' => ['sometimes', 'required', 'timezone:all'],
            'digestTime' => ['sometimes', 'required', 'date_format:H:i'],
        ], attributes: ['name' => __('fields.name.workspace')]);
        $settings = $workspace->settings ?? [];

        if (isset($input['digestTime'])) {
            $settings['digestTime'] = $input['digestTime'];
        }

        $workspace->update([
            'name' => $input['name'] ?? $workspace->name,
            'locale' => $input['locale'] ?? $workspace->locale,
            'timezone' => $input['timezone'] ?? $workspace->timezone,
            'settings' => $settings,
        ]);

        return Answer::record($this->resource->workspace($workspace));
    }

    public function modules(Workspace $workspace): JsonResponse
    {
        return Answer::record([
            'channels' => $this->modules->forms(ModuleConfig::CHANNELS),
            'checks' => $this->modules->forms(ModuleConfig::CHECKS),
            'issueTrackers' => $this->modules->forms(ModuleConfig::ISSUE_TRACKERS),
            'exporters' => $this->modules->forms(ModuleConfig::EXPORTERS),
        ]);
    }
}
