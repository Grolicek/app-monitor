<?php

declare(strict_types=1);

namespace App\Http\Api\Controllers;

use App\Http\Api\Resources\SettingsResource;
use App\Http\Api\Support\Answer;
use App\Http\Api\Support\ModuleConfig;
use App\Models\Check;
use App\Models\Environment;
use App\Models\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final readonly class CheckController
{
    private const int DEFAULT_INTERVAL_SECONDS = 60;

    public function __construct(private SettingsResource $resource, private ModuleConfig $modules) {}

    public function index(Workspace $workspace, Environment $environment): JsonResponse
    {
        return Answer::list($environment->checks()->orderBy('name')->orderBy('id')->get()->map($this->resource->check(...)));
    }

    public function store(Request $request, Workspace $workspace, Environment $environment): JsonResponse
    {
        $input = $request->validate([
            'type' => ['required', $this->modules->knownTypes(ModuleConfig::CHECKS)],
            ...$this->rules('required', $environment->id),
        ]);
        $check = $environment->checks()->create([
            'type' => $input['type'],
            'name' => $input['name'],
            'config' => $this->modules->validate($workspace, ModuleConfig::CHECKS, $input['type'], $request->array('config')),
            'service_id' => $input['serviceId'] ?? null,
            'interval_seconds' => $input['intervalSeconds'] ?? self::DEFAULT_INTERVAL_SECONDS,
            'is_enabled' => $input['isEnabled'] ?? true,
        ]);

        return Answer::record($this->resource->check($check->refresh()), 201);
    }

    public function update(Request $request, Workspace $workspace, Check $check): JsonResponse
    {
        $input = $request->validate($this->rules('sometimes', $check->environment_id));
        $config = $request->has('config')
            ? $this->modules->validate($workspace, ModuleConfig::CHECKS, $check->type, $request->array('config'), $check->config)
            : $check->config;
        $check->update([
            'name' => $input['name'] ?? $check->name,
            'config' => $config,
            'service_id' => array_key_exists('serviceId', $input) ? $input['serviceId'] : $check->service_id,
            'interval_seconds' => $input['intervalSeconds'] ?? $check->interval_seconds,
            'is_enabled' => $input['isEnabled'] ?? $check->is_enabled,
        ]);

        return Answer::record($this->resource->check($check));
    }

    public function destroy(Workspace $workspace, Check $check): JsonResponse
    {
        $check->delete();

        return Answer::none();
    }

    /** @return array<string, list<mixed>> */
    private function rules(string $presence, int $environmentId): array
    {
        return [
            'name' => [$presence, 'required', 'string', 'max:100'],
            'config' => ['sometimes', 'array'],
            'serviceId' => ['sometimes', 'nullable', 'integer', 'max_digits:18', Rule::exists('services', 'id')->where('environment_id', $environmentId)],
            'intervalSeconds' => ['sometimes', 'integer', 'min:30', 'max:86400'],
            'isEnabled' => ['sometimes', 'boolean'],
        ];
    }
}
