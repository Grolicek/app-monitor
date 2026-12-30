<?php

declare(strict_types=1);

namespace App\Modules\Live;

use App\Core\Enums\ChangedPart;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Turns committed changes into signals. A web request gathers them until its answer has left, every other process
 * speaks right after the commit because its work can take long.
 */
final class ChangeCollector
{
    private const string ENVIRONMENT = 'environment';

    private const string PROBLEM = 'problem';

    private const string PROJECT = 'project';

    private const string WORKSPACE = 'workspace';

    /** @var array<string, array<int, array<string, true>>> */
    private array $changes = [];

    /** @var array<int, array{workspace: int, project: int}> */
    private array $places = [];

    public function __construct(
        private readonly Hub $hub,
        private readonly PublishWindow $window,
        private readonly Listeners $listeners,
        private readonly bool $speaksAtOnce,
    ) {}

    public function environment(int $id, ChangedPart $part): void
    {
        $this->note(self::ENVIRONMENT, $id, $part);
    }

    public function problem(int $id): void
    {
        $this->note(self::PROBLEM, $id, ChangedPart::Problems);
    }

    public function project(int $id): void
    {
        $this->note(self::PROJECT, $id, ChangedPart::Settings);
    }

    public function workspace(int $id): void
    {
        $this->note(self::WORKSPACE, $id, ChangedPart::Settings);
    }

    public function flush(): void
    {
        $changes = $this->changes;
        $this->changes = [];

        if ($changes === [] || ! $this->hub->isReady()) {
            return;
        }

        rescue(function () use ($changes): void {
            foreach ($this->environmentsOf($changes) as $id => $parts) {
                $this->speak(self::ENVIRONMENT, $id, $parts, fn (): ?array => $this->placeOf($id));
            }

            foreach ($changes[self::PROJECT] ?? [] as $id => $parts) {
                $this->speak(self::PROJECT, $id, $parts, fn (): ?array => $this->placeOfProject($id));
            }

            foreach ($changes[self::WORKSPACE] ?? [] as $id => $parts) {
                $this->speak(self::WORKSPACE, $id, $parts, static fn (): array => ['workspace' => $id, 'project' => null]);
            }
        });
    }

    private function note(string $kind, int $id, ChangedPart $part): void
    {
        if (! $this->hub->isConfigured()) {
            return;
        }

        DB::afterCommit(function () use ($kind, $id, $part): void {
            $this->changes[$kind][$id][$part->value] = true;

            if ($this->speaksAtOnce) {
                $this->flush();
            }
        });
    }

    /**
     * @param  array<string, true>  $parts
     * @param  Closure(): (array{workspace: int, project: int|null}|null)  $find
     */
    private function speak(string $kind, int $id, array $parts, Closure $find): void
    {
        $place = "{$kind}-{$id}";
        $free = $this->window->claim($place, array_keys($parts));
        $found = $free === [] ? null : $find();

        if ($found === null) {
            return;
        }

        $message = json_encode([
            'workspace' => $found['workspace'],
            'environment' => $kind === self::ENVIRONMENT ? $id : null,
            'parts' => $free,
        ], JSON_THROW_ON_ERROR);

        if (! $this->hub->publish($this->listeners->of($found['workspace'], $found['project']), $message)) {
            $this->window->release($place, $free);
        }
    }

    /**
     * @param  array<string, array<int, array<string, true>>>  $changes
     * @return array<int, array<string, true>>
     */
    private function environmentsOf(array $changes): array
    {
        $environments = $changes[self::ENVIRONMENT] ?? [];
        $problems = $changes[self::PROBLEM] ?? [];

        if ($problems !== []) {
            foreach (DB::table('problems')->whereIn('id', array_keys($problems))->distinct()->pluck('environment_id') as $id) {
                $environments[(int) $id][ChangedPart::Problems->value] = true;
            }
        }

        return $environments;
    }

    /** @return array{workspace: int, project: int}|null */
    private function placeOf(int $environmentId): ?array
    {
        if (! isset($this->places[$environmentId])) {
            $projectId = DB::table('environments')->where('id', $environmentId)->value('project_id');
            $place = $projectId === null ? null : $this->placeOfProject((int) $projectId);

            if ($place === null) {
                return null;
            }

            $this->places[$environmentId] = $place;
        }

        return $this->places[$environmentId];
    }

    /** @return array{workspace: int, project: int}|null */
    private function placeOfProject(int $projectId): ?array
    {
        $workspaceId = DB::table('projects')->where('id', $projectId)->value('workspace_id');

        return $workspaceId === null ? null : ['workspace' => (int) $workspaceId, 'project' => $projectId];
    }
}
