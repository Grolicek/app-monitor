<?php

declare(strict_types=1);

namespace App\Http\Api\Controllers;

use App\Http\Api\Queries\EnvironmentDetails;
use App\Http\Api\Queries\WorkspaceOverview;
use App\Http\Api\Support\AccessToken;
use App\Http\Api\Support\Answer;
use App\Http\Api\Support\EnvironmentRemover;
use App\Http\Api\Support\UniqueSlug;
use App\Models\Environment;
use App\Models\Project;
use App\Models\Workspace;
use App\Modules\Ingest\Security\EnvironmentDirectory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final readonly class EnvironmentController
{
    private const int LONGEST_QUIET_MINUTES = 10_080;

    private const int HIGHEST_LIMIT = 1_000_000;

    public function __construct(
        private EnvironmentDetails $details,
        private EnvironmentDirectory $directory,
        private WorkspaceOverview $overview,
    ) {}

    public function show(Workspace $workspace, Environment $environment): JsonResponse
    {
        return Answer::record($this->details->read($environment));
    }

    public function store(Request $request, Workspace $workspace, Project $project): JsonResponse
    {
        $input = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'isProduction' => ['sometimes', 'boolean'],
        ], attributes: ['name' => __('fields.name.environment')]);
        $token = AccessToken::generate();
        $environment = $project->environments()->create([
            'name' => $input['name'],
            'slug' => UniqueSlug::for($input['name'], $project->environments(), 'environment'),
            'is_production' => $input['isProduction'] ?? false,
            ...$token->columns(),
        ]);
        $this->overview->forget($workspace);

        return $this->withToken($environment, $token, 201);
    }

    public function update(Request $request, Workspace $workspace, Environment $environment): JsonResponse
    {
        $input = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:100'],
            'isProduction' => ['sometimes', 'boolean'],
            'limits' => ['sometimes', 'array'],
            'limits.*' => ['nullable', 'numeric', 'min:0', 'max:'.self::HIGHEST_LIMIT],
        ], attributes: ['name' => __('fields.name.environment')]);
        $environment->update([
            'name' => $input['name'] ?? $environment->name,
            'is_production' => $input['isProduction'] ?? $environment->is_production,
            'limits' => isset($input['limits']) ? $this->limits($input['limits']) : $environment->limits,
        ]);
        $this->changed($workspace, $environment);

        return Answer::record($this->details->read($environment));
    }

    public function destroy(Workspace $workspace, Environment $environment, EnvironmentRemover $remover): JsonResponse
    {
        $remover->remove($environment);
        $this->overview->forget($workspace);

        return Answer::none();
    }

    public function token(Workspace $workspace, Environment $environment): JsonResponse
    {
        $token = AccessToken::generate();
        $this->directory->forget($environment);
        $environment->update($token->columns());
        $this->directory->forget($environment);

        return $this->withToken($environment, $token);
    }

    public function quiet(Request $request, Workspace $workspace, Environment $environment): JsonResponse
    {
        $input = $request->validate(['minutes' => ['required', 'integer', 'min:0', 'max:'.self::LONGEST_QUIET_MINUTES]]);
        $minutes = (int) $input['minutes'];
        $environment->update(['quiet_until' => $minutes === 0 ? null : now()->addMinutes($minutes)]);
        $this->changed($workspace, $environment);

        return Answer::record($this->details->read($environment));
    }

    private function withToken(Environment $environment, AccessToken $token, int $status = 200): JsonResponse
    {
        $environment = Environment::query()->with('project')->findOrFail($environment->id);

        return Answer::record([...$this->details->read($environment), 'token' => $token->plain], $status);
    }

    private function changed(Workspace $workspace, Environment $environment): void
    {
        $this->directory->forget($environment);
        $this->overview->forget($workspace);
    }

    /**
     * Keep only the values that differ from the defaults. A limit sent as null returns to its default.
     *
     * @param  array<string, int|float|string|null>  $limits
     * @return array<string, int|float>
     */
    private function limits(array $limits): array
    {
        $defaults = config('monitor.limits');
        $unknown = array_diff_key($limits, $defaults);

        if ($unknown !== []) {
            throw ValidationException::withMessages(['limits.'.array_key_first($unknown) => __('This limit does not exist.')]);
        }

        $numbers = array_map(fn (int|float|string $value): int|float => $value + 0, array_filter($limits, fn (mixed $value): bool => $value !== null));

        return array_filter($numbers, fn (int|float $value, string $key): bool => $value != $defaults[$key], ARRAY_FILTER_USE_BOTH);
    }
}
