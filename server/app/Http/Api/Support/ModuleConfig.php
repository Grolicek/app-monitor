<?php

declare(strict_types=1);

namespace App\Http\Api\Support;

use App\Core\Contracts\Channel;
use App\Core\Contracts\Check;
use App\Core\Contracts\Exporter;
use App\Core\Contracts\IssueTracker;
use App\Core\ModuleRegistry;
use App\Models\Environment;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\In;
use Illuminate\Validation\ValidationException;

/**
 * Checks and shows the configuration of a module without ever returning its secrets.
 */
final readonly class ModuleConfig
{
    public const string CHANNELS = Channel::class;

    public const string CHECKS = Check::class;

    public const string ISSUE_TRACKERS = IssueTracker::class;

    public const string EXPORTERS = Exporter::class;

    public function __construct(private ModuleRegistry $registry, private ModuleForms $forms) {}

    /** @param  class-string  $contract */
    public function knownTypes(string $contract): In
    {
        return Rule::in(array_keys($this->registry->all($contract)));
    }

    /**
     * @param  class-string  $contract
     * @return list<array{key: string, fields: list<array<string, mixed>>}>
     */
    public function forms(string $contract): array
    {
        $forms = [];

        foreach ($this->registry->all($contract) as $key => $module) {
            $forms[] = ['key' => $key, 'fields' => $this->forms->fields($module)];
        }

        return $forms;
    }

    /**
     * A secret sent as null keeps the stored value.
     *
     * @param  class-string  $contract
     * @param  array<string, mixed>  $input
     * @param  array<string, mixed>  $stored
     * @return array<string, mixed>
     */
    public function validate(Workspace $workspace, string $contract, string $type, array $input, array $stored = []): array
    {
        $module = $this->registry->all($contract)[$type];
        $rules = $module::rules();

        foreach ($this->forms->namesOfType($module, 'secret') as $secret) {
            if (($input[$secret] ?? null) === null && isset($stored[$secret])) {
                $input[$secret] = $stored[$secret];
            }
        }

        $validator = Validator::make($input, $rules, attributes: __('fields.module'));

        if ($validator->fails()) {
            throw ValidationException::withMessages(Arr::prependKeysWith($validator->errors()->toArray(), 'config.'));
        }

        $config = $validator->validated();

        foreach ($this->forms->namesOfType($module, 'project_list') as $name) {
            $this->ensureOwnProjects($workspace, (array) ($config[$name] ?? []), "config.{$name}");
        }

        foreach ($this->forms->namesOfType($module, 'environment_list') as $name) {
            $this->ensureOwnEnvironments($workspace, (array) ($config[$name] ?? []), "config.{$name}");
        }

        return $config;
    }

    /** @param  array<mixed>  $projectIds */
    public function ensureOwnProjects(Workspace $workspace, array $projectIds, string $field): void
    {
        if (! $this->isOwned($workspace->projects()->getQuery(), $projectIds)) {
            throw ValidationException::withMessages([$field => __('Choose projects of this workspace.')]);
        }
    }

    /** @param  array<mixed>  $environmentIds */
    private function ensureOwnEnvironments(Workspace $workspace, array $environmentIds, string $field): void
    {
        $environments = Environment::query()->whereRelation('project', 'workspace_id', $workspace->id);

        if (! $this->isOwned($environments, $environmentIds)) {
            throw ValidationException::withMessages([$field => __('Choose environments of this workspace.')]);
        }
    }

    /**
     * @param  Builder<covariant Model>  $owned
     * @param  array<mixed>  $ids
     */
    private function isOwned(Builder $owned, array $ids): bool
    {
        $unique = array_unique(array_filter($ids, is_int(...)));

        return count($unique) === count($ids) && $owned->whereKey($unique)->count() === count($unique);
    }

    /**
     * @param  class-string  $contract
     * @param  array<string, mixed>  $config
     */
    public function withoutSecrets(string $contract, string $type, array $config): object
    {
        $module = $this->registry->all($contract)[$type] ?? null;

        if ($module === null) {
            return (object) [];
        }

        foreach ($this->forms->namesOfType($module, 'secret') as $secret) {
            $config[$secret] = null;
        }

        return (object) $config;
    }
}
