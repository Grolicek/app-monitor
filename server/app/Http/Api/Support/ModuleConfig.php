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
use Illuminate\Contracts\Validation\Validator as ValidatorContract;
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
     * A secret sent as null keeps the stored value, but it never follows a changed address on its own.
     *
     * @param  class-string  $contract
     * @param  array<string, mixed>  $input
     * @param  array<string, mixed>  $stored
     * @return array<string, mixed>
     */
    public function validate(Workspace $workspace, string $contract, string $type, array $input, array $stored = []): array
    {
        $module = $this->registry->all($contract)[$type];
        $keptSecrets = [];

        foreach ($this->forms->namesOfType($module, 'secret') as $secret) {
            if (($input[$secret] ?? null) === null && isset($stored[$secret])) {
                $input[$secret] = $stored[$secret];
                $keptSecrets[] = $secret;
            }
        }

        $validator = Validator::make($input, $module::rules(), attributes: __('fields.module'));

        if ($keptSecrets !== [] && $this->hasNewAddress($module, $stored, $input)) {
            $validator->after(function (ValidatorContract $validator) use ($keptSecrets): void {
                foreach ($keptSecrets as $secret) {
                    $validator->errors()->add($secret, __('fields.secret_again', ['field' => __("fields.module.{$secret}")]));
                }
            });
        }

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

    /**
     * Whether two configurations of the same module lead to different places. Every address and every required value
     * counts, for example the path of a project.
     *
     * @param  class-string  $contract
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    public function leadsElsewhere(string $contract, string $type, array $before, array $after): bool
    {
        $fields = array_filter(
            $this->forms->fields($this->registry->all($contract)[$type]),
            fn (array $field): bool => $field['type'] !== 'secret' && ($field['required'] || isset($field['isAddress'])),
        );

        return $this->differs($fields, $before, $after);
    }

    /**
     * @param  class-string  $module
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    private function hasNewAddress(string $module, array $before, array $after): bool
    {
        $addresses = array_filter($this->forms->fields($module), fn (array $field): bool => isset($field['isAddress']));

        return $this->differs($addresses, $before, $after);
    }

    /**
     * @param  array<array<string, mixed>>  $fields
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    private function differs(array $fields, array $before, array $after): bool
    {
        foreach ($fields as $field) {
            $default = $field['default'] ?? null;

            if ($this->comparable($before[$field['name']] ?? $default) !== $this->comparable($after[$field['name']] ?? $default)) {
                return true;
            }
        }

        return false;
    }

    private function comparable(mixed $value): string
    {
        return is_scalar($value) ? rtrim((string) $value, '/') : (string) json_encode($value);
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
