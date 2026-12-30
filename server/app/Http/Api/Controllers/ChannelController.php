<?php

declare(strict_types=1);

namespace App\Http\Api\Controllers;

use App\Core\Enums\Severity;
use App\Http\Api\Resources\SettingsResource;
use App\Http\Api\Support\Answer;
use App\Http\Api\Support\ModuleConfig;
use App\Models\Channel;
use App\Models\Workspace;
use App\Modules\Problems\Channels\DeliveryFailed;
use App\Modules\Problems\Notifications\ChannelTester;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final readonly class ChannelController
{
    public function __construct(private SettingsResource $resource, private ModuleConfig $modules) {}

    public function index(Workspace $workspace): JsonResponse
    {
        return Answer::list($workspace->channels()->orderBy('name')->orderBy('id')->get()->map($this->resource->channel(...)));
    }

    public function store(Request $request, Workspace $workspace): JsonResponse
    {
        $input = $request->validate([
            'type' => ['required', $this->modules->knownTypes(ModuleConfig::CHANNELS)],
            ...$this->rules('required'),
        ]);
        $channel = $workspace->channels()->create([
            'type' => $input['type'],
            'name' => $input['name'],
            'config' => $this->modules->validate($workspace, ModuleConfig::CHANNELS, $input['type'], $request->array('config')),
            'minimum_severity' => $input['minimumSeverity'] ?? Severity::Warning,
            'project_ids' => $this->projectIds($workspace, $input['projectIds'] ?? null),
            'is_escalation' => $input['isEscalation'] ?? false,
            'is_enabled' => $input['isEnabled'] ?? true,
        ]);

        return Answer::record($this->resource->channel($channel->refresh()), 201);
    }

    public function update(Request $request, Workspace $workspace, Channel $channel): JsonResponse
    {
        $input = $request->validate($this->rules('sometimes'));
        $config = $request->has('config')
            ? $this->modules->validate($workspace, ModuleConfig::CHANNELS, $channel->type, $request->array('config'), $channel->config)
            : $channel->config;
        $channel->update([
            'name' => $input['name'] ?? $channel->name,
            'config' => $config,
            'minimum_severity' => $input['minimumSeverity'] ?? $channel->minimum_severity,
            'project_ids' => array_key_exists('projectIds', $input)
                ? $this->projectIds($workspace, $input['projectIds'])
                : $channel->project_ids,
            'is_escalation' => $input['isEscalation'] ?? $channel->is_escalation,
            'is_enabled' => $input['isEnabled'] ?? $channel->is_enabled,
        ]);

        return Answer::record($this->resource->channel($channel));
    }

    public function destroy(Workspace $workspace, Channel $channel): JsonResponse
    {
        $channel->delete();

        return Answer::none();
    }

    public function test(Workspace $workspace, Channel $channel, ChannelTester $tester): JsonResponse
    {
        try {
            $tester->send($channel);
        } catch (DeliveryFailed $exception) {
            throw ValidationException::withMessages(['channel' => $exception->getMessage()]);
        }

        return Answer::none();
    }

    /**
     * @param  list<mixed>|null  $ids
     * @return list<int>|null
     */
    private function projectIds(Workspace $workspace, ?array $ids): ?array
    {
        if ($ids === null) {
            return null;
        }

        $ids = array_map(intval(...), $ids);
        $this->modules->ensureOwnProjects($workspace, $ids, 'projectIds');

        return $ids;
    }

    /** @return array<string, list<mixed>> */
    private function rules(string $presence): array
    {
        return [
            'name' => [$presence, 'required', 'string', 'max:100'],
            'config' => ['sometimes', 'array'],
            'minimumSeverity' => ['sometimes', Rule::enum(Severity::class)],
            'projectIds' => ['sometimes', 'nullable', 'list', 'max:500'],
            'projectIds.*' => ['integer', 'distinct', 'max_digits:18'],
            'isEscalation' => ['sometimes', 'boolean'],
            'isEnabled' => ['sometimes', 'boolean'],
        ];
    }
}
