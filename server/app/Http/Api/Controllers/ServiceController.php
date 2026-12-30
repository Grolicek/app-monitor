<?php

declare(strict_types=1);

namespace App\Http\Api\Controllers;

use App\Http\Api\Queries\WorkspaceOverview;
use App\Http\Api\Resources\ServiceResource;
use App\Http\Api\Support\Answer;
use App\Models\Service;
use App\Models\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final readonly class ServiceController
{
    private const int LONGEST_INTERVAL_SECONDS = 604_800;

    public function __construct(private WorkspaceOverview $overview) {}

    public function update(Request $request, Workspace $workspace, Service $service): JsonResponse
    {
        $input = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:100'],
            'expectedEverySeconds' => ['sometimes', 'nullable', 'integer', 'min:10', 'max:'.self::LONGEST_INTERVAL_SECONDS],
            'dependsOn' => ['sometimes', 'array', 'max:50'],
            'dependsOn.*' => ['integer', 'distinct', 'min:1', 'max_digits:18'],
        ], attributes: ['name' => __('fields.name.service')]);

        DB::transaction(function () use ($service, $input): void {
            $service->update([
                'name' => $input['name'] ?? $service->name,
                'expected_every_seconds' => array_key_exists('expectedEverySeconds', $input)
                    ? $input['expectedEverySeconds']
                    : $service->expected_every_seconds,
            ]);

            if (isset($input['dependsOn'])) {
                $this->changeDependencies($service, array_map(intval(...), $input['dependsOn']));
            }
        });
        $this->overview->forget($workspace);

        return Answer::record(ServiceResource::make($service->load('dependencies:id')));
    }

    public function destroy(Workspace $workspace, Service $service): JsonResponse
    {
        $service->delete();
        $this->overview->forget($workspace);

        return Answer::none();
    }

    /** @param  list<int>  $ids */
    private function changeDependencies(Service $service, array $ids): void
    {
        $siblings = $service->environment->services()->whereKeyNot($service->id)->whereKey($ids)->count();

        if ($siblings !== count($ids)) {
            throw ValidationException::withMessages(['dependsOn' => __('Choose other services of the same environment.')]);
        }

        if ($ids !== [] && $this->leadsTo($ids, $service->id)) {
            throw ValidationException::withMessages(['dependsOn' => __('These services would depend on each other in a circle.')]);
        }

        $service->dependencies()->sync($ids);
    }

    /** @param  non-empty-list<int>  $from */
    private function leadsTo(array $from, int $target): bool
    {
        $placeholders = implode(',', array_fill(0, count($from), '?'));
        $rows = DB::select(
            "with recursive reachable(id) as (
                select depends_on_id from service_dependencies where service_id in ({$placeholders})
                union
                select dependency.depends_on_id from service_dependencies dependency join reachable on dependency.service_id = reachable.id
            ) select 1 from reachable where id = ? limit 1",
            [...$from, $target],
        );

        return $rows !== [];
    }
}
