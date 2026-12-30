<?php

declare(strict_types=1);

namespace App\Http\Api\Controllers;

use App\Http\Api\Resources\SettingsResource;
use App\Http\Api\Support\AccessToken;
use App\Http\Api\Support\Answer;
use App\Http\Api\Support\ModuleConfig;
use App\Models\Export;
use App\Models\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final readonly class ExportController
{
    public function __construct(private SettingsResource $resource, private ModuleConfig $modules) {}

    public function index(Workspace $workspace): JsonResponse
    {
        $exports = $workspace->exports()->orderBy('name')->orderBy('id')->get();

        return Answer::list($exports->map($this->resource->export(...)));
    }

    public function store(Request $request, Workspace $workspace): JsonResponse
    {
        $input = $request->validate([
            'type' => ['required', $this->modules->knownTypes(ModuleConfig::EXPORTERS)],
            ...$this->rules('required'),
        ]);
        $token = AccessToken::generate();
        $export = $workspace->exports()->create([
            'type' => $input['type'],
            'name' => $input['name'],
            'config' => $this->modules->validate($workspace, ModuleConfig::EXPORTERS, $input['type'], $request->array('config')),
            'is_enabled' => $input['isEnabled'] ?? true,
            ...$token->columns(),
        ]);

        return $this->withToken($export->refresh(), $token, 201);
    }

    public function update(Request $request, Workspace $workspace, Export $export): JsonResponse
    {
        $input = $request->validate($this->rules('sometimes'));
        $config = $request->has('config')
            ? $this->modules->validate($workspace, ModuleConfig::EXPORTERS, $export->type, $request->array('config'), $export->config)
            : $export->config;
        $hasNewConfig = $config != $export->config;
        $export->update([
            'name' => $input['name'] ?? $export->name,
            'config' => $config,
            'is_enabled' => $input['isEnabled'] ?? $export->is_enabled,
            ...($hasNewConfig ? ['summary' => null, 'summarized_at' => null] : []),
        ]);

        return Answer::record($this->resource->export($export));
    }

    public function destroy(Workspace $workspace, Export $export): JsonResponse
    {
        $export->delete();

        return Answer::none();
    }

    public function token(Workspace $workspace, Export $export): JsonResponse
    {
        $token = AccessToken::generate();
        $export->update($token->columns());

        return $this->withToken($export, $token);
    }

    private function withToken(Export $export, AccessToken $token, int $status = 200): JsonResponse
    {
        return Answer::record([...$this->resource->export($export), 'token' => $token->plain], $status);
    }

    /** @return array<string, list<mixed>> */
    private function rules(string $presence): array
    {
        return [
            'name' => [$presence, 'required', 'string', 'max:100'],
            'config' => ['sometimes', 'array'],
            'isEnabled' => ['sometimes', 'boolean'],
        ];
    }
}
